# Container images

Built or mirrored once by CI into the staging ECR registry and replicated, digest unchanged, to production (ADR-0024).

| Image | Source | Tag |
| --- | --- | --- |
| `alotempo/release-runner` | [release-runner/Dockerfile](release-runner/Dockerfile) | Git tree hash of `images/release-runner` (rebuilt only when it changes) |
| `alotempo/cloudflared` | Upstream image mirrored by digest from [mirrors.json](mirrors.json) | Upstream version |

Images carry SBOM and SLSA provenance attestations and are scanned on push. Tags are immutable; deployments reference digests.

To update a mirror, change the tag and digest in `mirrors.json` together (read the digest from the registry, never copy it from a third party).
