# Runbook: approving a production release

Owner: Serhat Narin. Related: [ADR-0030](../adr/0030-production-release-pipeline.md), [ADR-0023](../adr/0023-production-approval-gate.md).

Production workloads change only through the CodePipeline `alotempo-production-release`. CI hands it a bundle when the production workloads change; the pipeline plans, waits for your approval and applies exactly the plan you approved.

## Approve
1. You get an e-mail from the release topic (confirm the SNS subscription once).
2. Sign in to the access portal, open **alotempo-production → AlotempoProductionApprover**.
3. CodePipeline → `alotempo-production-release`. Open the **Plan** stage's build details and read the section `===== Plan to approve =====`.
4. On the **Approve** stage click **Review** on `OwnerApproval`, then **Approve** or **Reject** with a comment.

Do not click **Release change**: the approver role cannot start executions, by design.

## When a release fails
- Read the failed build's log (Plan or Apply stage → build details → **View entire log**). The approver role can read both log groups.
- Fix the cause in Git and push. When the last release of unchanged workloads failed in plan or apply, CI hands the same workloads over again, so a fresh plan arrives for approval. A saved plan is never re-applied after a failure.
- A plan you rejected is not handed over again until the workloads change.
