# Media node image (FreeSWITCH)

FreeSWITCH 1.11.5 with sofia-sip 1.13.20 and spandsp 3.1.2, each built from its release tag and verified against the commit (`build.sh`), on Debian trixie pinned by digest. Runs on the media nodes in the private subnets (ADR-0041).

FreeSWITCH is a media engine here: every call that arrives from an edge node is handed to call control over an outbound event socket (ADR-0007), which decides what to answer, play, bridge, record or mix. There are no users, registrations, directory or routing rules in this configuration. Modules are only those in [modules.conf](modules.conf) (core tools, conferencing, Opus, WAV/native files, tones, fax/DTMF, event socket, SIP, console log).

| Port | Purpose | Reachable from |
| --- | --- | --- |
| SIP 5060 (TCP/UDP) | Calls from and to the edge nodes | `EDGE_CIDRS` only (ACL; security groups the same) |
| RTP 16384-32767 | Media to rtpengine on the edges | Edge nodes |
| Event socket 8021 | Call control | `CALL_CONTROL_CIDRS` and the node itself |

## Runtime contract

- `PRIVATE_IP`, `EDGE_CIDRS`, `CALL_CONTROL_CIDRS` (comma-separated), `CALL_CONTROL_ADDRESS` (`host:port` of call control's outbound event-socket listener): validated by the entrypoint.
- `EVENT_SOCKET_PASSWORD` (Secrets Manager): 32-128 letters and digits.
- Optional `MAX_SESSIONS` (500), `SESSIONS_PER_SECOND` (30), `FREESWITCH_LOG_LEVEL` (`warning`; `err`, `notice`, `info` allowed).
- Read-only root filesystem; tmpfs `/run/freeswitch` and an encrypted volume at `/var/lib/freeswitch/recordings`, both owned by uid 10003.

## Logs

FreeSWITCH stays PID 1; its console output passes through a redaction filter that masks SIP user parts and stand-alone digit runs of 7 to 15 (E.164 numbers), so phone numbers never reach CloudWatch (rulebook 04).

## Draining and health

`freeswitch-drain [max-seconds]` pauses new inbound calls and waits for active calls to end. The image health check asks the core over the event socket whether the `edge` SIP profile is running.

## Tests

`media/tests/run-tests.sh` (CI job `media-edge`): calls from an edge reach call control with the edge's headers and can be answered; SIP from non-edge addresses and event-socket connections from outside call control are refused; no call control means a clean 503; logs carry no phone numbers, SIP users or secrets.
