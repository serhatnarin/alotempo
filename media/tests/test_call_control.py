"""End-to-end call tests: a real FreeSWITCH media node driven by the real
call-control service against the real schema (ADR-0042).

The test plays the edge on both sides: it delivers calls to the media node
from the edge address and accepts the legs the media node sends back to the
edge (agent or carrier). Routing data comes from call-control-seed.sql. The
tests check what each side receives and what call control records:

- an inbound call to a tenant number rings the queue's available agent,
  connects, and is recorded with the agent, answer and end times;
- an agent's outbound call to an allowed destination goes to the carrier
  route set with the tenant's caller ID, and is recorded;
- calls to unknown numbers and to destinations outside the allow-list are
  refused and never reach the edge.
"""

from __future__ import annotations

import os
import queue
import re
import socket
import subprocess
import threading
import time
import unittest
import uuid

MEDIA_NODE = "127.0.0.3"
EDGE = "127.0.0.1"
EDGE_PORT = int(os.environ.get("EDGE_SIP_PORT", "5070"))
PSQL = os.environ["CALL_CONTROL_PSQL"].split()

AGENT = "0194a3b2-7c1d-7e00-8000-00000000a9e1"
TENANT = "0194a3b2-7c1d-7e00-8000-0000000000e2"
NUMBER = "+442071234567"
CALLER = "+905321234567"

SDP = (
    "v=0\r\no=edge 1 1 IN IP4 127.0.0.1\r\ns=-\r\nc=IN IP4 127.0.0.1\r\nt=0 0\r\n"
    "m=audio {port} RTP/AVP 0 101\r\na=rtpmap:0 PCMU/8000\r\n"
    "a=rtpmap:101 telephone-event/8000\r\na=sendrecv\r\na=ptime:20\r\n"
)


class Message:
    def __init__(self, raw: str) -> None:
        head, _, self.body = raw.partition("\r\n\r\n")
        lines = head.split("\r\n")
        self.first = lines[0]
        self.headers: list[tuple[str, str]] = []
        for line in lines[1:]:
            name, _, value = line.partition(":")
            self.headers.append((name.strip().lower(), value.strip()))

    @property
    def method(self) -> str:
        return "" if self.first.startswith("SIP/2.0") else self.first.split(" ", 1)[0]

    @property
    def ruri(self) -> str:
        return self.first.split(" ")[1]

    @property
    def status(self) -> int:
        return int(self.first.split(" ", 2)[1]) if self.first.startswith("SIP/2.0") else 0

    def get(self, name: str) -> str | None:
        return next((v for n, v in self.headers if n == name.lower()), None)

    def all(self, name: str) -> list[str]:
        return [v for n, v in self.headers if n == name.lower()]

    def reply(self, status: int, reason: str, body: str = "", to_tag: str = "edgeleg") -> str:
        to = self.get("to") or ""
        if ";tag=" not in to:
            to += f";tag={to_tag}"
        lines = [f"SIP/2.0 {status} {reason}", *[f"Via: {v}" for v in self.all("via")],
                 f"From: {self.get('from')}", f"To: {to}", f"Call-ID: {self.get('call-id')}",
                 f"CSeq: {self.get('cseq')}", f"Contact: <sip:edge@{EDGE}:{EDGE_PORT};transport=tcp>"]
        if body:
            lines.append("Content-Type: application/sdp")
        lines += [f"Content-Length: {len(body.encode())}", "", body]
        return "\r\n".join(lines)


class Reader:
    """Splits a TCP byte stream into SIP messages."""

    def __init__(self, sock: socket.socket) -> None:
        self.sock = sock
        self.buffer = b""

    def next(self, timeout: float) -> Message:
        self.sock.settimeout(timeout)
        while True:
            end = self.buffer.find(b"\r\n\r\n")
            if end >= 0:
                head = self.buffer[:end].decode()
                match = re.search(r"(?im)^content-length\s*:\s*(\d+)", head)
                total = end + 4 + (int(match.group(1)) if match else 0)
                if len(self.buffer) >= total:
                    raw, self.buffer = self.buffer[:total].decode(), self.buffer[total:]
                    return Message(raw)
            chunk = self.sock.recv(65536)
            if not chunk:
                raise ConnectionError("closed")
            self.buffer += chunk


class EdgeListener(threading.Thread):
    """The edge as the media node sees it when it calls out: answers every
    INVITE (or refuses it with `refuse`), acknowledges BYE, and queues what it
    received for the test."""

    def __init__(self, refuse: int | None = None) -> None:
        super().__init__(daemon=True)
        self.server = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
        self.server.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
        self.server.bind((EDGE, EDGE_PORT))
        self.server.listen()
        self.refuse = refuse
        self.received: queue.Queue[Message] = queue.Queue()
        self.closed = threading.Event()
        self.connections: list[socket.socket] = []

    def run(self) -> None:
        while not self.closed.is_set():
            try:
                conn, _ = self.server.accept()
            except OSError:
                return
            self.connections.append(conn)
            threading.Thread(target=self.serve, args=(conn,), daemon=True).start()

    def serve(self, conn: socket.socket) -> None:
        reader = Reader(conn)
        with conn:
            while not self.closed.is_set():
                try:
                    message = reader.next(timeout=30)
                except (OSError, ConnectionError):
                    return
                self.received.put(message)
                if message.method == "INVITE":
                    if self.refuse is not None:
                        conn.sendall(message.reply(self.refuse, "Refused").encode())
                    else:
                        conn.sendall(message.reply(200, "OK", SDP.format(port=41000)).encode())
                elif message.method in ("BYE", "CANCEL", "OPTIONS", "INFO", "UPDATE"):
                    conn.sendall(message.reply(200, "OK").encode())

    def expect(self, method: str, timeout: float = 15) -> Message:
        deadline = time.monotonic() + timeout
        while time.monotonic() < deadline:
            try:
                message = self.received.get(timeout=max(0.1, deadline - time.monotonic()))
            except queue.Empty:
                break
            if message.method == method:
                return message
        raise AssertionError(f"the edge received no {method}")

    def close(self) -> None:
        self.closed.set()
        # shutdown wakes the thread blocked in accept(); close alone would
        # leave the port listening for the next test.
        try:
            self.server.shutdown(socket.SHUT_RDWR)
        except OSError:
            pass
        self.server.close()
        # The media node reuses TCP connections; close them so the next
        # test's listener receives its calls.
        for conn in self.connections:
            try:
                conn.shutdown(socket.SHUT_RDWR)
            except OSError:
                pass
            conn.close()


class Caller:
    """A call delivered to the media node by the edge."""

    def __init__(self) -> None:
        self.sock = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
        self.sock.bind((EDGE, 0))
        self.sock.connect((MEDIA_NODE, 5060))
        self.port = self.sock.getsockname()[1]
        self.reader = Reader(self.sock)
        self.call_id = uuid.uuid4().hex
        self.to = ""
        self.contact = ""

    def close(self) -> None:
        self.sock.close()

    def request(self, method: str, ruri: str, cseq: int, headers: list[str], body: str = "") -> None:
        lines = [
            f"{method} {ruri} SIP/2.0",
            f"Via: SIP/2.0/TCP {EDGE}:{self.port};branch=z9hG4bK{uuid.uuid4().hex}",
            "Max-Forwards: 70",
            f"From: <sip:{self.caller}@{EDGE}>;tag=caller",
            f"To: {self.to or f'<sip:{self.dialled}@{MEDIA_NODE}>'}",
            f"Call-ID: {self.call_id}",
            f"CSeq: {cseq} {method}",
            f"Contact: <sip:edge@{EDGE}:{self.port};transport=tcp>",
            *headers,
        ]
        if body:
            lines.append("Content-Type: application/sdp")
        lines += [f"Content-Length: {len(body.encode())}", "", body]
        self.sock.sendall("\r\n".join(lines).encode())

    def invite(self, caller: str, dialled: str, headers: list[str]) -> None:
        self.caller, self.dialled = caller, dialled
        self.request("INVITE", f"sip:{dialled}@{MEDIA_NODE}:5060;transport=tcp", 1, headers, SDP.format(port=40000))

    def final(self, timeout: float = 20) -> Message:
        while True:
            message = self.reader.next(timeout)
            if message.status >= 200:
                return message
            if message.method == "BYE":
                self.sock.sendall(message.reply(200, "OK").encode())

    def ack(self, answer: Message) -> None:
        self.to = answer.get("to") or ""
        self.contact = re.search(r"<([^>]+)>", answer.get("contact") or "").group(1)
        self.request("ACK", self.contact, 1, [])

    def bye(self) -> Message:
        self.request("BYE", self.contact, 2, [])
        return self.final()


def sql(query: str) -> str:
    return subprocess.run([*PSQL, "-Atc", query], capture_output=True, text=True, check=True).stdout.strip()


def reset_agent() -> None:
    # Bind the tenant: the owner is subject to forced row-level security too.
    sql(f"BEGIN; SELECT set_config('app.tenant_id', '{TENANT}', true); "
        f"UPDATE agent_states SET status = 'available', active_call_id = NULL, reserved_by = NULL "
        f"WHERE user_id = '{AGENT}'; COMMIT;")


def latest_record() -> list[str]:
    row = sql(f"BEGIN; SELECT set_config('app.tenant_id', '{TENANT}', true); "
              "SELECT direction, from_e164, to_e164, coalesce(user_id::text, ''), "
              "answered_at IS NOT NULL, ended_at IS NOT NULL, coalesce(hangup_cause, '') "
              "FROM call_records ORDER BY started_at DESC LIMIT 1; COMMIT;")
    return row.splitlines()[-2].split("|")


def wait_for_end() -> list[str]:
    deadline = time.monotonic() + 10
    record = latest_record()
    while record[5] != "t" and time.monotonic() < deadline:
        time.sleep(0.2)
        record = latest_record()
    return record


class CallControlTest(unittest.TestCase):
    def setUp(self) -> None:
        reset_agent()

    def edge(self, refuse: int | None = None) -> EdgeListener:
        listener = EdgeListener(refuse)
        listener.start()
        self.addCleanup(listener.close)
        return listener

    def caller(self) -> Caller:
        caller = Caller()
        self.addCleanup(caller.close)
        return caller

    def test_an_inbound_call_rings_the_queues_available_agent_and_is_recorded(self) -> None:
        edge = self.edge()
        call = self.caller()
        call.invite(CALLER, NUMBER, ["X-Alotempo-Source: carrier", "X-Alotempo-Carrier: 100"])

        offer = edge.expect("INVITE")
        self.assertEqual(f"sip:{AGENT}@{EDGE}:{EDGE_PORT};transport=tcp", offer.ruri)
        self.assertEqual("agent", offer.get("x-alotempo-target"))

        answer = call.final()
        self.assertEqual(200, answer.status, answer.first)
        call.ack(answer)
        time.sleep(1)
        self.assertEqual(200, call.bye().status)
        edge.expect("BYE")

        direction, source, dialled, user, answered, ended, cause = wait_for_end()
        self.assertEqual(["inbound", CALLER, NUMBER, AGENT, "t", "t"], [direction, source, dialled, user, answered, ended])
        self.assertEqual("NORMAL_CLEARING", cause)
        self.assertEqual("|", sql(
            f"BEGIN; SELECT set_config('app.tenant_id', '{TENANT}', true); "
            f"SELECT coalesce(active_call_id::text, ''), coalesce(reserved_by::text, '') "
            f"FROM agent_states WHERE user_id = '{AGENT}'; COMMIT;").splitlines()[-2])

    def test_an_agents_outbound_call_goes_to_the_carrier_with_the_tenants_caller_id(self) -> None:
        edge = self.edge()
        call = self.caller()
        expiry = int(time.time()) + 600
        call.invite(AGENT, CALLER, ["X-Alotempo-Source: browser", f"X-Alotempo-Agent: {expiry}:{AGENT}"])

        offer = edge.expect("INVITE")
        self.assertTrue(offer.ruri.startswith(f"sip:{CALLER}@{EDGE}:{EDGE_PORT}"), offer.ruri)
        self.assertEqual("carrier", offer.get("x-alotempo-target"))
        self.assertEqual("100", offer.get("x-alotempo-route-set"))
        self.assertIn(NUMBER, offer.get("from") or "")

        answer = call.final()
        self.assertEqual(200, answer.status, answer.first)
        call.ack(answer)
        time.sleep(1)
        self.assertEqual(200, call.bye().status)

        record = wait_for_end()
        self.assertEqual(["outbound", NUMBER, CALLER, AGENT, "t", "t"], record[:6])

    def test_a_destination_outside_the_allow_list_is_refused_before_the_edge(self) -> None:
        edge = self.edge()
        call = self.caller()
        expiry = int(time.time()) + 600
        call.invite(AGENT, "+442079460000", ["X-Alotempo-Source: browser", f"X-Alotempo-Agent: {expiry}:{AGENT}"])

        self.assertEqual(403, call.final().status)
        with self.assertRaises(AssertionError):
            edge.expect("INVITE", timeout=2)

    def test_a_call_to_an_unknown_number_is_refused(self) -> None:
        edge = self.edge()
        call = self.caller()
        call.invite(CALLER, "+442070000000", ["X-Alotempo-Source: carrier"])

        self.assertEqual(404, call.final().status)
        with self.assertRaises(AssertionError):
            edge.expect("INVITE", timeout=2)


if __name__ == "__main__":
    unittest.main(verbosity=2)
