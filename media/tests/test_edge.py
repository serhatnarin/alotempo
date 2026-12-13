"""Behaviour tests for the SIP edge image (ADR-0041).

Runs against a Kamailio started from the image with test values (see
run-tests.sh): health and metrics, the WebSocket handshake rules, and agent
authentication with short-lived HMAC credentials.
"""

from __future__ import annotations

import asyncio
import base64
import hashlib
import hmac
import os
import re
import subprocess
import time
import unittest
import urllib.error
import urllib.request
import uuid

import websockets

HOST = os.environ.get("EDGE_HOST", "127.0.0.1")
DOMAIN = os.environ["SIP_DOMAIN"]
SECRET = os.environ["SIP_EPHEMERAL_SECRET"]
PREVIOUS_SECRET = os.environ["SIP_EPHEMERAL_SECRET_PREVIOUS"]
CTL = os.environ.get("KAMCMD", "kamcmd -s unix:/run/kamailio/kamailio_ctl").split()


def http_get(path: str) -> tuple[int, str]:
    try:
        with urllib.request.urlopen(f"http://{HOST}:9090{path}", timeout=5) as response:
            return response.status, response.read().decode()
    except urllib.error.HTTPError as error:
        return error.code, error.read().decode()


def credentials(user: str, lifetime: int = 600, secret: str = SECRET) -> tuple[str, str]:
    username = f"{int(time.time()) + lifetime}:{user}"
    digest = hmac.new(secret.encode(), username.encode(), hashlib.sha256).digest()
    return username, base64.b64encode(digest).decode()


class Sip:
    """Minimal SIP-over-WebSocket user agent for the tests."""

    def __init__(self, ws) -> None:
        self.ws = ws
        self.call_id = uuid.uuid4().hex
        self.cseq = 0
        self.tag = uuid.uuid4().hex[:10]

    async def request(self, method: str, ruri: str, from_user: str, to_user: str,
                      authorization: str | None = None) -> tuple[int, dict[str, str]]:
        self.cseq += 1
        branch = "z9hG4bK" + uuid.uuid4().hex
        lines = [
            f"{method} {ruri} SIP/2.0",
            f"Via: SIP/2.0/WSS {uuid.uuid4().hex[:8]}.invalid;branch={branch}",
            "Max-Forwards: 70",
            f"From: <sip:{from_user}@{DOMAIN}>;tag={self.tag}",
            f"To: <sip:{to_user}@{DOMAIN}>",
            f"Call-ID: {self.call_id}",
            f"CSeq: {self.cseq} {method}",
            f"Contact: <sip:{from_user}@{uuid.uuid4().hex[:8]}.invalid;transport=ws>",
        ]
        if method == "REGISTER":
            lines.append("Expires: 300")
        if authorization:
            header = "Authorization" if method == "REGISTER" else "Proxy-Authorization"
            lines.append(f"{header}: {authorization}")
        lines += ["Content-Length: 0", "", ""]
        await self.ws.send("\r\n".join(lines))
        while True:
            message = await asyncio.wait_for(self.ws.recv(), timeout=5)
            status = int(message.split(" ", 2)[1])
            if status >= 200:
                headers = {}
                for line in message.split("\r\n")[1:]:
                    if ":" in line:
                        name, value = line.split(":", 1)
                        headers[name.strip().lower()] = value.strip()
                return status, headers

    @staticmethod
    def digest(challenge: str, method: str, ruri: str, username: str, password: str) -> str:
        realm = re.search(r'realm="([^"]+)"', challenge).group(1)
        nonce = re.search(r'nonce="([^"]+)"', challenge).group(1)
        cnonce = uuid.uuid4().hex
        ha1 = hashlib.md5(f"{username}:{realm}:{password}".encode()).hexdigest()
        ha2 = hashlib.md5(f"{method}:{ruri}".encode()).hexdigest()
        response = hashlib.md5(f"{ha1}:{nonce}:00000001:{cnonce}:auth:{ha2}".encode()).hexdigest()
        return (f'Digest username="{username}", realm="{realm}", nonce="{nonce}", '
                f'uri="{ruri}", response="{response}", algorithm=MD5, qop=auth, '
                f'nc=00000001, cnonce="{cnonce}"')


async def connect(client_ip: str | None = "203.0.113.7"):
    headers = {"CF-Connecting-IP": client_ip} if client_ip else {}
    return await websockets.connect(
        f"ws://{HOST}:8080/", subprotocols=["sip"], additional_headers=headers, open_timeout=5,
    )


async def register(user: str, username: str, password: str, to_user: str | None = None) -> int:
    async with await connect() as ws:
        sip = Sip(ws)
        ruri = f"sip:{DOMAIN}"
        status, headers = await sip.request("REGISTER", ruri, user, to_user or user)
        if status != 401:
            return status
        auth = Sip.digest(headers["www-authenticate"], "REGISTER", ruri, username, password)
        status, _ = await sip.request("REGISTER", ruri, user, to_user or user, auth)
        return status


class EdgeTest(unittest.TestCase):
    def test_credential_signature_matches_the_web_app_test_vector(self) -> None:
        # Same vector as web/tests/Feature/Telephony/SipCredentialsTest.php.
        username = "1797200000:0194a3b2-7c1d-7e00-8000-000000000001"
        signing_material = b"alotempo-test-vector-secret-0123456789"
        expected_signature = "gqu2vyMBGdjX5qaX4rd5Xi042NHp5SZf+mEZ7hEHYmM="
        digest = hmac.new(signing_material, username.encode(), hashlib.sha256).digest()
        self.assertEqual(base64.b64encode(digest).decode(), expected_signature)

    def test_health_and_metrics(self) -> None:
        self.assertEqual(http_get("/health"), (200, "ok\n"))
        status, body = http_get("/metrics")
        self.assertEqual(status, 200)
        self.assertIn("kamailio_", body)

    def test_websocket_requires_the_client_address_from_cloudflare(self) -> None:
        with self.assertRaises(websockets.exceptions.InvalidStatus) as refused:
            asyncio.run(connect(client_ip=None))
        self.assertEqual(refused.exception.response.status_code, 403)

    def test_register_with_valid_credentials(self) -> None:
        user = str(uuid.uuid4())
        self.assertEqual(asyncio.run(register(user, *credentials(user))), 200)

    def test_previous_secret_still_works_during_rotation(self) -> None:
        user = str(uuid.uuid4())
        self.assertEqual(asyncio.run(register(user, *credentials(user, secret=PREVIOUS_SECRET))), 200)

    def test_register_with_wrong_secret_is_refused(self) -> None:
        user = str(uuid.uuid4())
        self.assertNotEqual(asyncio.run(register(user, *credentials(user, secret="x" * 48))), 200)

    def test_register_with_expired_credentials_is_refused(self) -> None:
        user = str(uuid.uuid4())
        self.assertNotEqual(asyncio.run(register(user, *credentials(user, lifetime=-60))), 200)

    def test_credentials_only_register_their_own_user(self) -> None:
        user, other = str(uuid.uuid4()), str(uuid.uuid4())
        self.assertEqual(asyncio.run(register(user, *credentials(user), to_user=other)), 403)

    def test_invite_requires_authentication(self) -> None:
        async def invite() -> int:
            async with await connect() as ws:
                status, _ = await Sip(ws).request("INVITE", f"sip:queue@{DOMAIN}", "someone", "queue")
                return status
        self.assertEqual(asyncio.run(invite()), 407)

    def test_draining_turns_health_red(self) -> None:
        subprocess.run([*CTL, "htable.seti", "node", "draining", "1"], check=True, capture_output=True)
        try:
            self.assertEqual(http_get("/health")[0], 503)
        finally:
            subprocess.run([*CTL, "htable.seti", "node", "draining", "0"], check=True, capture_output=True)
        self.assertEqual(http_get("/health")[0], 200)


if __name__ == "__main__":
    unittest.main(verbosity=2)
