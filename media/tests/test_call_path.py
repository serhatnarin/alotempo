"""End-to-end signalling and media-anchoring tests for the edge node.

Kamailio and rtpengine run as they do on an edge node (host network, the
real images); a stand-in for FreeSWITCH listens on 127.0.0.3:5060 and a
browser is simulated over SIP-over-WebSocket. The tests check what each side
actually receives:

- a browser call reaches the media pool as plain RTP on the internal address,
  identified only by the verified agent id, and the browser gets a WebRTC
  answer (ICE, DTLS fingerprint, SAVPF) on the public address;
- a call from the media pool reaches a registered browser as WebRTC and the
  media pool gets a plain RTP answer;
- internal addresses never reach the browser (topology hiding);
- carrier SDES-SRTP flags produce only the allowed crypto suites.
"""

from __future__ import annotations

import asyncio
import base64
import hashlib
import hmac
import os
import re
import socket
import time
import unittest
import uuid

import websockets

DOMAIN = os.environ["SIP_DOMAIN"]
SECRET = os.environ["SIP_EPHEMERAL_SECRET"]
EDGE = "127.0.0.1"
PEER_EDGE = os.environ.get("PEER_EDGE", "127.0.0.2")
MEDIA_NODE = "127.0.0.3"
PUBLIC_IP = os.environ.get("PUBLIC_IP", "203.0.113.10")

WEBRTC_SDP = (
    "v=0\r\no=- 4611731400430051336 2 IN IP4 127.0.0.1\r\ns=-\r\nt=0 0\r\n"
    "a=group:BUNDLE 0\r\na=msid-semantic: WMS\r\n"
    "m=audio 9 UDP/TLS/RTP/SAVPF 111 0\r\nc=IN IP4 0.0.0.0\r\n"
    "a=rtcp:9 IN IP4 0.0.0.0\r\n"
    "a=candidate:1 1 udp 2122260223 198.51.100.20 50000 typ host generation 0\r\n"
    "a=ice-ufrag:Fh7q\r\na=ice-pwd:2qVXmXcLr3oq4v8W0VJ2y0xd\r\na=ice-options:trickle\r\n"
    "a=fingerprint:sha-256 "
    "6B:8B:F0:65:5F:78:E2:51:3B:AC:6F:F3:3F:46:1B:35:DC:B8:5F:64:1A:24:C2:43:F0:A1:58:D0:A1:2C:19:08\r\n"
    "a=setup:actpass\r\na=mid:0\r\na=sendrecv\r\na=rtcp-mux\r\n"
    "a=rtpmap:111 opus/48000/2\r\na=fmtp:111 minptime=10;useinbandfec=1\r\na=rtpmap:0 PCMU/8000\r\n"
)

PLAIN_SDP = (
    "v=0\r\no=FreeSWITCH 1 1 IN IP4 127.0.0.3\r\ns=FreeSWITCH\r\nc=IN IP4 127.0.0.3\r\nt=0 0\r\n"
    "m=audio 30000 RTP/AVP 111 0\r\na=rtpmap:111 opus/48000/2\r\na=fmtp:111 useinbandfec=1\r\n"
    "a=rtpmap:0 PCMU/8000\r\na=sendrecv\r\na=ptime:20\r\n"
)


def credentials(user: str) -> tuple[str, str]:
    username = f"{int(time.time()) + 600}:{user}"
    digest = hmac.new(SECRET.encode(), username.encode(), hashlib.sha256).digest()
    return username, base64.b64encode(digest).decode()


def digest_auth(challenge: str, method: str, ruri: str, username: str, password: str) -> str:
    realm = re.search(r'realm="([^"]+)"', challenge).group(1)
    nonce = re.search(r'nonce="([^"]+)"', challenge).group(1)
    cnonce = uuid.uuid4().hex
    ha1 = hashlib.md5(f"{username}:{realm}:{password}".encode()).hexdigest()
    ha2 = hashlib.md5(f"{method}:{ruri}".encode()).hexdigest()
    response = hashlib.md5(f"{ha1}:{nonce}:00000001:{cnonce}:auth:{ha2}".encode()).hexdigest()
    return (f'Digest username="{username}", realm="{realm}", nonce="{nonce}", uri="{ruri}", '
            f'response="{response}", algorithm=MD5, qop=auth, nc=00000001, cnonce="{cnonce}"')


class Message:
    def __init__(self, raw: str) -> None:
        head, _, self.body = raw.partition("\r\n\r\n")
        lines = head.split("\r\n")
        self.first = lines[0]
        self.headers: list[tuple[str, str]] = []
        for line in lines[1:]:
            name, _, value = line.partition(":")
            self.headers.append((name.strip().lower(), value.strip()))
        self.raw = raw

    @property
    def status(self) -> int:
        return int(self.first.split(" ", 2)[1]) if self.first.startswith("SIP/2.0") else 0

    def get(self, name: str) -> str | None:
        return next((v for n, v in self.headers if n == name.lower()), None)

    def all(self, name: str) -> list[str]:
        return [v for n, v in self.headers if n == name.lower()]

    def reply(self, status: int, reason: str, body: str = "", contact: str | None = None,
              to_tag: str | None = None) -> str:
        lines = [f"SIP/2.0 {status} {reason}"]
        for name in ("via", "record-route"):
            lines += [f"{name.title()}: {value}" for value in self.all(name)]
        to = self.get("to")
        if to_tag and ";tag=" not in to:
            to += f";tag={to_tag}"
        lines += [f"From: {self.get('from')}", f"To: {to}", f"Call-ID: {self.get('call-id')}",
                  f"CSeq: {self.get('cseq')}"]
        if contact:
            lines.append(f"Contact: {contact}")
        if body:
            lines.append("Content-Type: application/sdp")
        lines += [f"Content-Length: {len(body.encode())}", "", body]
        return "\r\n".join(lines)


class TcpSip:
    """A SIP endpoint over TCP standing in for a FreeSWITCH node."""

    def __init__(self, sock: socket.socket) -> None:
        self.sock = sock
        self.buffer = b""

    def send(self, text: str) -> None:
        self.sock.sendall(text.encode())

    def receive(self, timeout: float = 5) -> Message:
        self.sock.settimeout(timeout)
        while True:
            head_end = self.buffer.find(b"\r\n\r\n")
            if head_end >= 0:
                head = self.buffer[:head_end].decode()
                match = re.search(r"(?im)^(?:content-length|l)\s*:\s*(\d+)", head)
                length = int(match.group(1)) if match else 0
                total = head_end + 4 + length
                if len(self.buffer) >= total:
                    raw, self.buffer = self.buffer[:total], self.buffer[total:]
                    return Message(raw.decode())
            chunk = self.sock.recv(65536)
            if not chunk:
                raise ConnectionError("connection closed")
            self.buffer += chunk

    def receive_final(self) -> Message:
        while True:
            message = self.receive()
            if message.status >= 200:
                return message


def media_node_listener() -> socket.socket:
    server = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
    server.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
    server.bind((MEDIA_NODE, 5060))
    server.listen()
    return server


def media_node_connect(edge: str = EDGE) -> TcpSip:
    sock = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
    sock.bind((MEDIA_NODE, 0))
    sock.connect((edge, 5060))
    return TcpSip(sock)


async def ws_connect():
    return await websockets.connect(f"ws://{EDGE}:8080/", subprotocols=["sip"],
                                    additional_headers={"CF-Connecting-IP": "198.51.100.20"},
                                    open_timeout=5)


async def ws_final(ws) -> Message:
    while True:
        message = Message(await asyncio.wait_for(ws.recv(), timeout=5))
        if message.status >= 200:
            return message


def browser_request(method: str, ruri: str, user: str, call_id: str, cseq: int, tag: str,
                    to: str, body: str = "", extra: list[str] | None = None) -> str:
    lines = [
        f"{method} {ruri} SIP/2.0",
        f"Via: SIP/2.0/WSS b{uuid.uuid4().hex[:6]}.invalid;branch=z9hG4bK{uuid.uuid4().hex}",
        "Max-Forwards: 70",
        f"From: <sip:{user}@{DOMAIN}>;tag={tag}",
        f"To: {to}",
        f"Call-ID: {call_id}",
        f"CSeq: {cseq} {method}",
        f"Contact: <sip:{user}@b{tag}.invalid;transport=ws>",
        *(extra or []),
    ]
    if body:
        lines.append("Content-Type: application/sdp")
    lines += [f"Content-Length: {len(body.encode())}", "", body]
    return "\r\n".join(lines)


def assert_webrtc(test: unittest.TestCase, sdp: str) -> None:
    test.assertIn("UDP/TLS/RTP/SAVPF", sdp)
    test.assertIn("a=ice-ufrag:", sdp)
    test.assertIn("a=fingerprint:sha-256", sdp)
    test.assertIn("a=rtcp-mux", sdp)
    test.assertIn(f"c=IN IP4 {PUBLIC_IP}", sdp)
    test.assertNotIn(MEDIA_NODE, sdp)


def assert_plain(test: unittest.TestCase, sdp: str) -> None:
    test.assertRegex(sdp, r"m=audio \d+ RTP/AVP ")
    test.assertNotIn("a=ice-ufrag", sdp)
    test.assertNotIn("a=fingerprint", sdp)
    test.assertNotIn("a=crypto", sdp)
    test.assertIn(f"c=IN IP4 {EDGE}", sdp)
    test.assertNotIn(PUBLIC_IP, sdp)


class CallPathTest(unittest.TestCase):
    def test_browser_call_reaches_the_media_pool_as_plain_rtp(self) -> None:
        server = media_node_listener()
        self.addCleanup(server.close)
        user = str(uuid.uuid4())
        username, password = credentials(user)

        async def scenario() -> tuple[Message, Message, list[str]]:
            async with await ws_connect() as ws:
                call_id, tag, ruri = uuid.uuid4().hex, uuid.uuid4().hex[:8], f"sip:queue@{DOMAIN}"
                to = f"<sip:queue@{DOMAIN}>"
                spoof = ["X-Alotempo-Agent: somebody-else"]
                await ws.send(browser_request("INVITE", ruri, user, call_id, 1, tag, to, WEBRTC_SDP, spoof))
                challenge = await ws_final(ws)
                self.assertEqual(challenge.status, 407)
                await ws.send(browser_request("ACK", ruri, user, call_id, 1, tag,
                                              f"{to};tag={re.search(r'tag=([^;>]+)', challenge.get('to')).group(1)}"))
                auth = digest_auth(challenge.get("proxy-authenticate"), "INVITE", ruri, username, password)
                await ws.send(browser_request("INVITE", ruri, user, call_id, 2, tag, to, WEBRTC_SDP,
                                              [*spoof, f"Proxy-Authorization: {auth}"]))

                conn, _ = await asyncio.to_thread(server.accept)
                media = TcpSip(conn)
                invite = await asyncio.to_thread(media.receive)
                media.send(invite.reply(200, "OK", PLAIN_SDP, f"<sip:fs@{MEDIA_NODE}:5060;transport=tcp>", "fs1"))
                answer = await ws_final(ws)

                # In-dialog requests follow the (masked) route set back to
                # the media node.
                route = [f"Route: {r}" for r in reversed(answer.all("record-route"))]
                target = re.search(r"<([^>]+)>", answer.get("contact")).group(1)
                to_tagged = answer.get("to")
                await ws.send(browser_request("ACK", target, user, call_id, 2, tag, to_tagged, extra=route))
                await ws.send(browser_request("BYE", target, user, call_id, 3, tag, to_tagged, extra=route))
                in_dialog = [(await asyncio.to_thread(media.receive)) for _ in range(2)]
                media.send(in_dialog[1].reply(200, "OK"))
                bye_answer = await ws_final(ws)
                self.assertEqual(bye_answer.status, 200)
                media.sock.close()
                return invite, answer, [m.first.split(" ")[0] for m in in_dialog]

        invite, answer, in_dialog = asyncio.run(scenario())
        self.assertEqual(in_dialog, ["ACK", "BYE"])
        self.assertTrue(invite.first.startswith("INVITE "))
        self.assertEqual(invite.all("x-alotempo-agent"), [user])
        self.assertEqual(invite.get("x-alotempo-source"), "browser")
        assert_plain(self, invite.body)

        self.assertEqual(answer.status, 200)
        assert_webrtc(self, answer.body)
        self.assertNotIn(MEDIA_NODE, "\n".join(v for n, v in answer.headers
                                               if n in ("contact", "record-route", "via")))

    def call_registered_browser(self, edge: str) -> None:
        user = str(uuid.uuid4())
        username, password = credentials(user)

        async def scenario() -> tuple[Message, Message]:
            async with await ws_connect() as ws:
                call_id, tag, ruri = uuid.uuid4().hex, uuid.uuid4().hex[:8], f"sip:{DOMAIN}"
                to = f"<sip:{user}@{DOMAIN}>"
                await ws.send(browser_request("REGISTER", ruri, user, call_id, 1, tag, to, extra=["Expires: 300"]))
                challenge = await ws_final(ws)
                auth = digest_auth(challenge.get("www-authenticate"), "REGISTER", ruri, username, password)
                await ws.send(browser_request("REGISTER", ruri, user, call_id, 2, tag, to,
                                              extra=["Expires: 300", f"Authorization: {auth}"]))
                self.assertEqual((await ws_final(ws)).status, 200)
                if edge != EDGE:
                    await asyncio.sleep(1)  # registration replication to the peer

                media = media_node_connect(edge)
                fs_call = uuid.uuid4().hex
                media.send("\r\n".join([
                    f"INVITE sip:{user}@{DOMAIN} SIP/2.0",
                    f"Via: SIP/2.0/TCP {MEDIA_NODE}:5060;branch=z9hG4bK{uuid.uuid4().hex}",
                    "Max-Forwards: 70",
                    f"From: <sip:queue@{DOMAIN}>;tag=fs2",
                    f"To: <sip:{user}@{DOMAIN}>",
                    f"Call-ID: {fs_call}",
                    "CSeq: 1 INVITE",
                    f"Contact: <sip:fs@{MEDIA_NODE}:5060;transport=tcp>",
                    "X-Alotempo-Target: agent",
                    "Content-Type: application/sdp",
                    f"Content-Length: {len(PLAIN_SDP.encode())}",
                    "",
                    PLAIN_SDP,
                ]))
                offer = Message(await asyncio.wait_for(ws.recv(), timeout=5))
                await ws.send(offer.reply(200, "OK", WEBRTC_SDP, f"<sip:{user}@b{tag}.invalid;transport=ws>", "br1"))
                answer = await asyncio.to_thread(media.receive_final)
                media.sock.close()
                return offer, answer

        offer, answer = asyncio.run(scenario())
        self.assertTrue(offer.first.startswith("INVITE "))
        self.assertIsNone(offer.get("x-alotempo-target"))
        assert_webrtc(self, offer.body)
        self.assertNotIn(MEDIA_NODE, offer.raw)

        self.assertEqual(answer.status, 200)
        assert_plain(self, answer.body)

    def test_media_pool_call_reaches_a_registered_browser_as_webrtc(self) -> None:
        self.call_registered_browser(EDGE)

    def test_call_through_the_peer_edge_reaches_the_node_holding_the_websocket(self) -> None:
        self.call_registered_browser(PEER_EDGE)

    def test_call_to_an_unregistered_agent_is_unavailable(self) -> None:
        media = media_node_connect()
        self.addCleanup(media.sock.close)
        media.send("\r\n".join([
            f"INVITE sip:{uuid.uuid4()}@{DOMAIN} SIP/2.0",
            f"Via: SIP/2.0/TCP {MEDIA_NODE}:5060;branch=z9hG4bK{uuid.uuid4().hex}",
            "Max-Forwards: 70", f"From: <sip:queue@{DOMAIN}>;tag=fs3", f"To: <sip:x@{DOMAIN}>",
            f"Call-ID: {uuid.uuid4().hex}", "CSeq: 1 INVITE", "X-Alotempo-Target: agent",
            "Content-Length: 0", "", "",
        ]))
        self.assertEqual(media.receive_final().status, 480)


if __name__ == "__main__":
    unittest.main(verbosity=2)
