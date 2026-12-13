"""rtpengine control tests: the carrier SRTP policy (ADR-0041).

Kamailio translates its flag string into these NG parameters; the test
sends them directly so the crypto policy is checked independently of SIP.
"""

from __future__ import annotations

import os
import re
import socket
import unittest
import uuid

PUBLIC_IP = os.environ.get("PUBLIC_IP", "203.0.113.10")
NG = ("127.0.0.1", 2223)

PLAIN_SDP = (
    "v=0\r\no=FreeSWITCH 1 1 IN IP4 127.0.0.3\r\ns=FreeSWITCH\r\nc=IN IP4 127.0.0.3\r\nt=0 0\r\n"
    "m=audio 30010 RTP/AVP 8 0 101\r\na=rtpmap:8 PCMA/8000\r\na=rtpmap:0 PCMU/8000\r\n"
    "a=rtpmap:101 telephone-event/8000\r\na=sendrecv\r\n"
)


def bencode(value) -> bytes:
    if isinstance(value, str):
        value = value.encode()
    if isinstance(value, bytes):
        return str(len(value)).encode() + b":" + value
    if isinstance(value, int):
        return b"i%de" % value
    if isinstance(value, list):
        return b"l" + b"".join(bencode(v) for v in value) + b"e"
    if isinstance(value, dict):
        return b"d" + b"".join(bencode(k) + bencode(v) for k, v in sorted(value.items())) + b"e"
    raise TypeError(value)


def ng(command: dict) -> str:
    cookie = uuid.uuid4().hex[:8]
    with socket.socket(socket.AF_INET, socket.SOCK_DGRAM) as sock:
        sock.settimeout(3)
        sock.sendto(cookie.encode() + b" " + bencode(command), NG)
        reply = sock.recv(65535).decode(errors="replace")
    assert reply.startswith(cookie), reply
    return reply


class CarrierSrtpTest(unittest.TestCase):
    def offer_to_carrier(self, srtp: bool) -> str:
        command = {
            "command": "offer",
            "call-id": uuid.uuid4().hex,
            "from-tag": "fs4",
            "sdp": PLAIN_SDP,
            "replace": ["origin", "session-connection"],
            "direction": ["internal", "external"],
            "ICE": "remove",
            "DTLS": "off",
            "flags": ["trust-address"],
            "transport-protocol": "RTP/SAVP" if srtp else "RTP/AVP",
        }
        if srtp:
            command["flags"] += [
                "SDES-only-AES_CM_128_HMAC_SHA1_80", "SDES-only-AES_256_CM_HMAC_SHA1_80",
                "SDES-encrypted_srtp", "SDES-encrypted_srtcp", "SDES-authenticated_srtp",
            ]
        reply = ng(command)
        self.assertIn("6:result2:ok", reply)
        return reply

    def test_srtp_carrier_gets_only_the_allowed_suites_on_the_public_address(self) -> None:
        sdp = self.offer_to_carrier(srtp=True)
        self.assertRegex(sdp, r"m=audio \d+ RTP/SAVP ")
        suites = set(re.findall(r"a=crypto:\d+ (\S+)", sdp))
        self.assertEqual(suites, {"AES_CM_128_HMAC_SHA1_80", "AES_256_CM_HMAC_SHA1_80"})
        self.assertNotIn("UNENCRYPTED", sdp)
        self.assertNotIn("UNAUTHENTICATED", sdp)
        self.assertIn(f"c=IN IP4 {PUBLIC_IP}", sdp)
        self.assertNotIn("a=fingerprint", sdp)
        self.assertNotIn("127.0.0.3", sdp)

    def test_carrier_without_srtp_gets_plain_rtp(self) -> None:
        sdp = self.offer_to_carrier(srtp=False)
        self.assertRegex(sdp, r"m=audio \d+ RTP/AVP ")
        self.assertNotIn("a=crypto", sdp)


if __name__ == "__main__":
    unittest.main(verbosity=2)
