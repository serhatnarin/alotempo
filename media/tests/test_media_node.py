"""Media node (FreeSWITCH) tests (ADR-0041, ADR-0007).

FreeSWITCH runs from the image on 127.0.0.3; the tests play an edge node
(SIP over TCP from an address in the edge list) and call control (an
outbound event-socket server on 127.0.0.1:8084):

- a call from an edge is handed to call control with the edge's headers,
  and call control can answer it (the edge gets a 200 with SDP);
- SIP from an address that is not an edge is refused;
- the event socket refuses addresses outside the call-control list;
- without call control the caller gets a clean 503;
- phone numbers and SIP user parts never reach the log.
"""

from __future__ import annotations

import os
import re
import socket
import subprocess
import threading
import time
import unittest
import uuid

MEDIA_NODE = "127.0.0.3"
EDGE = "127.0.0.1"
NOT_EDGE = "127.0.0.9"
CALL_CONTROL = ("127.0.0.1", 8084)
CALLER = "+905551234567"
LOGS = os.environ.get("FREESWITCH_LOGS", "docker logs media-freeswitch").split()

SDP = (
    "v=0\r\no=edge 1 1 IN IP4 127.0.0.1\r\ns=-\r\nc=IN IP4 127.0.0.1\r\nt=0 0\r\n"
    "m=audio 40000 RTP/AVP 111 8 0 101\r\na=rtpmap:111 opus/48000/2\r\na=fmtp:111 useinbandfec=1\r\n"
    "a=rtpmap:8 PCMA/8000\r\na=rtpmap:0 PCMU/8000\r\na=rtpmap:101 telephone-event/8000\r\n"
    "a=fmtp:101 0-16\r\na=sendrecv\r\n"
)


class Sip:
    def __init__(self, source: str) -> None:
        self.sock = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
        self.sock.bind((source, 0))
        self.sock.connect((MEDIA_NODE, 5060))
        self.source = source
        self.buffer = b""

    def close(self) -> None:
        self.sock.close()

    def invite(self, call_id: str, headers: list[str]) -> None:
        port = self.sock.getsockname()[1]
        lines = [
            f"INVITE sip:queue-a@{MEDIA_NODE}:5060;transport=tcp SIP/2.0",
            f"Via: SIP/2.0/TCP {self.source}:{port};branch=z9hG4bK{uuid.uuid4().hex}",
            "Max-Forwards: 70",
            f"From: <sip:{CALLER}@carrier.invalid>;tag=edge1",
            f"To: <sip:queue-a@{MEDIA_NODE}>",
            f"Call-ID: {call_id}",
            "CSeq: 1 INVITE",
            f"Contact: <sip:edge@{self.source}:{port};transport=tcp>",
            *headers,
            "Content-Type: application/sdp",
            f"Content-Length: {len(SDP.encode())}",
            "",
            SDP,
        ]
        self.sock.sendall("\r\n".join(lines).encode())

    def final(self, timeout: float = 10) -> tuple[int, str]:
        self.sock.settimeout(timeout)
        while True:
            end = self.buffer.find(b"\r\n\r\n")
            if end >= 0:
                head = self.buffer[:end].decode()
                match = re.search(r"(?im)^content-length\s*:\s*(\d+)", head)
                total = end + 4 + (int(match.group(1)) if match else 0)
                if len(self.buffer) >= total:
                    message, self.buffer = self.buffer[:total].decode(), self.buffer[total:]
                    status = int(message.split(" ", 2)[1])
                    if status >= 200:
                        return status, message
                    continue
            chunk = self.sock.recv(65536)
            if not chunk:
                raise ConnectionError("closed")
            self.buffer += chunk


class CallControl(threading.Thread):
    """Outbound event-socket server: answers the call and records what it saw."""

    def __init__(self) -> None:
        super().__init__(daemon=True)
        self.server = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
        self.server.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
        self.server.bind(CALL_CONTROL)
        self.server.listen()
        self.channel: dict[str, str] = {}
        self.done = threading.Event()

    def run(self) -> None:
        conn, _ = self.server.accept()
        with conn:
            conn.sendall(b"connect\n\n")
            data = b""
            while b"\n\n" not in data:
                data += conn.recv(65536)
            for line in data.decode().split("\n"):
                name, _, value = line.partition(": ")
                self.channel[name] = value
            conn.sendall(b"sendmsg\ncall-command: execute\nexecute-app-name: answer\n\n")
            time.sleep(1)
            conn.sendall(b"sendmsg\ncall-command: hangup\nhangup-cause: NORMAL_CLEARING\n\n")
            time.sleep(0.5)
        self.done.set()

    def close(self) -> None:
        self.server.close()


class MediaNodeTest(unittest.TestCase):
    def test_call_from_an_edge_is_handed_to_call_control(self) -> None:
        control = CallControl()
        control.start()
        self.addCleanup(control.close)
        sip = Sip(EDGE)
        self.addCleanup(sip.close)
        sip.invite(uuid.uuid4().hex, ["X-Alotempo-Source: carrier", "X-Alotempo-Carrier: carrier-a"])
        status, message = sip.final()
        self.assertEqual(status, 200)
        self.assertIn("m=audio", message)
        self.assertIn(f"c=IN IP4 {MEDIA_NODE}", message)
        self.assertTrue(control.done.wait(10))
        self.assertEqual(control.channel.get("variable_sip_h_X-Alotempo-Source"), "carrier")
        self.assertEqual(control.channel.get("variable_sip_h_X-Alotempo-Carrier"), "carrier-a")

    def test_sip_from_outside_the_edge_list_is_refused(self) -> None:
        sip = Sip(NOT_EDGE)
        self.addCleanup(sip.close)
        sip.invite(uuid.uuid4().hex, [])
        self.assertEqual(sip.final()[0], 403)

    def test_event_socket_refuses_addresses_outside_call_control(self) -> None:
        with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as esl:
            esl.bind((NOT_EDGE, 0))
            esl.settimeout(5)
            esl.connect((MEDIA_NODE, 8021))
            reply = b""
            try:
                while True:
                    chunk = esl.recv(4096)
                    if not chunk:
                        break
                    reply += chunk
            except (ConnectionResetError, socket.timeout):
                pass
        self.assertNotIn(b"auth/request", reply)

    def test_without_call_control_the_caller_gets_service_unavailable(self) -> None:
        sip = Sip(EDGE)
        self.addCleanup(sip.close)
        sip.invite(uuid.uuid4().hex, [])
        self.assertEqual(sip.final()[0], 503)

    def test_logs_contain_no_phone_numbers_or_sip_users(self) -> None:
        # Place a call of our own so the check never depends on test order,
        # then wait for FreeSWITCH's log thread and the redaction filter to
        # deliver its lines (logging is asynchronous).
        sip = Sip(EDGE)
        self.addCleanup(sip.close)
        sip.invite(uuid.uuid4().hex, [])
        sip.final()
        output = ""
        deadline = time.monotonic() + 15
        while time.monotonic() < deadline:
            log = subprocess.run(LOGS, capture_output=True, text=True, check=True)
            output = log.stdout + log.stderr
            if "sofia/edge/" in output:
                break
            time.sleep(0.5)
        self.assertIn("sofia/edge/", output)  # calls were logged
        self.assertNotIn(CALLER.lstrip("+"), output)
        self.assertNotIn("queue-a@", output)


if __name__ == "__main__":
    unittest.main(verbosity=2)
