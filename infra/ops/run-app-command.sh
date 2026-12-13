#!/usr/bin/env bash
# Runs one allow-listed artisan command as a one-off task of the web service
# (same image, task definition, network and application database role as
# the running service; never the schema owner or the RDS master), waits for
# it and prints its log. Used by the "Operations task" workflow (ADR-0047).
#
# Usage: run-app-command.sh <cluster> <artisan arguments...>
# Needs AWS credentials for the environment's deploy role and AWS_REGION.
set -euo pipefail

cluster="${1:?cluster}"
shift
[ "$#" -gt 0 ] || { echo "No command given." >&2; exit 2; }

service="$(aws ecs describe-services --cluster "$cluster" --services web \
  --query 'services[0].{taskDefinition:taskDefinition,network:networkConfiguration}' --output json)"
task_definition="$(jq -r .taskDefinition <<<"$service")"
network="$(jq -c .network <<<"$service")"
log_group="$(aws ecs describe-task-definition --task-definition "$task_definition" \
  --query 'taskDefinition.containerDefinitions[?name==`web`].logConfiguration.options."awslogs-group" | [0]' --output text)"

overrides="$(jq -n -c --args '{containerOverrides: [{name: "web", command: (["php", "artisan"] + $ARGS.positional + ["--no-interaction"])}]}' "$@")"

task_arn="$(aws ecs run-task --cluster "$cluster" --task-definition "$task_definition" \
  --launch-type FARGATE --platform-version LATEST --network-configuration "$network" \
  --overrides "$overrides" --started-by ops-task --propagate-tags TASK_DEFINITION \
  --query 'tasks[0].taskArn' --output text)"
echo "Task started: ${task_arn##*/}"

aws ecs wait tasks-stopped --cluster "$cluster" --tasks "$task_arn"

result="$(aws ecs describe-tasks --cluster "$cluster" --tasks "$task_arn" \
  --query 'tasks[0].{stopCode:stopCode,containers:containers[].{name:name,exit:exitCode,reason:reason}}' --output json)"
echo "Task result: ${result}"

echo "Command output:"
aws logs get-log-events --log-group-name "$log_group" \
  --log-stream-name "web/web/${task_arn##*/}" --start-from-head \
  --query 'events[].message' --output text | tr '\t' '\n'

[ "$(jq -r '.containers[] | select(.name == "web") | .exit' <<<"$result")" = "0" ]
