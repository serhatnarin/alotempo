#!/usr/bin/env bash
# Runs the one-off migration task (ADR-0036) and exits non-zero unless its
# container exits 0, so the web service never rolls onto an unmigrated
# schema. Called by Terraform (terraform_data.migrate) in CI for staging and
# in the release pipeline for production.
set -euo pipefail

: "${CLUSTER:?}" "${TASK_DEFINITION:?}" "${SUBNETS:?}" "${SECURITY_GROUP:?}" "${AWS_REGION:?}" "${LOG_GROUP:?}"

if [ -n "${ROLE_ARN:-}" ]; then
  creds="$(aws sts assume-role --role-arn "$ROLE_ARN" --role-session-name "alotempo-migrate-$$" --query Credentials --output json)"
  AWS_ACCESS_KEY_ID="$(jq -r .AccessKeyId <<<"$creds")"
  AWS_SECRET_ACCESS_KEY="$(jq -r .SecretAccessKey <<<"$creds")"
  AWS_SESSION_TOKEN="$(jq -r .SessionToken <<<"$creds")"
  export AWS_ACCESS_KEY_ID AWS_SECRET_ACCESS_KEY AWS_SESSION_TOKEN
fi

subnets_json="$(jq -R -c 'split(",")' <<<"$SUBNETS")"
network="{\"awsvpcConfiguration\":{\"subnets\":${subnets_json},\"securityGroups\":[\"${SECURITY_GROUP}\"],\"assignPublicIp\":\"DISABLED\"}}"

task_arn="$(aws ecs run-task --cluster "$CLUSTER" --task-definition "$TASK_DEFINITION" \
  --launch-type FARGATE --platform-version LATEST --network-configuration "$network" \
  --started-by terraform-migrate --propagate-tags TASK_DEFINITION \
  --query 'tasks[0].taskArn' --output text)"
echo "Migration task started: ${task_arn}"

# The default waiter gives up after 10 minutes; migrations get 30.
for _ in 1 2 3; do
  if aws ecs wait tasks-stopped --cluster "$CLUSTER" --tasks "$task_arn"; then break; fi
done

# Report the task's stop code and every container's own reason: a container
# that never started (image, secret or volume errors) has no exit code, and
# only its reason says why.
result="$(aws ecs describe-tasks --cluster "$CLUSTER" --tasks "$task_arn" \
  --query 'tasks[0].{status:lastStatus,stopCode:stopCode,reason:stoppedReason,containers:containers[].{name:name,exit:exitCode,reason:reason}}' \
  --output json)"
echo "Migration task result: ${result}"

[ "$(jq -r .status <<<"$result")" = "STOPPED" ] || { echo "Migration task did not stop in time." >&2; exit 1; }
[ "$(jq -r '.containers[] | select(.name == "migrate") | .exit' <<<"$result")" = "0" ] || {
  # The migration's own output (artisan messages and errors; the app logs no
  # personal data or secrets, rulebook 04) so a failed release says why.
  echo "Last lines of the migration log (${LOG_GROUP}):" >&2
  aws logs get-log-events --log-group-name "$LOG_GROUP" \
    --log-stream-name "migrate/migrate/${task_arn##*/}" --limit 50 \
    --query 'events[].message' --output text >&2 || echo "(log not readable)" >&2
  echo "Migration task failed; see the container reasons and log above." >&2
  exit 1
}
