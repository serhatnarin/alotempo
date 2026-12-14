# Lifecycle states of an environment (ADR-0051), planned against a mocked
# AWS provider: what exists in each state, what the database is snapshotted
# to, and that hibernation refuses to run under live tasks.

mock_provider "aws" {
  mock_data "aws_iam_policy_document" {
    defaults = {
      json = "{\"Version\":\"2012-10-17\",\"Statement\":[]}"
    }
  }
  mock_data "aws_region" {
    defaults = {
      region = "eu-central-1"
    }
  }
  mock_data "aws_caller_identity" {
    defaults = {
      account_id = "111111111111"
    }
  }
  mock_data "aws_iam_policy" {
    defaults = {
      arn = "arn:aws:iam::111111111111:policy/alotempo/alotempo-workload-boundary"
    }
  }
  mock_resource "aws_iam_role" {
    defaults = {
      arn = "arn:aws:iam::111111111111:role/alotempo/mock"
    }
  }
  mock_resource "aws_kms_key" {
    defaults = {
      arn = "arn:aws:kms:eu-central-1:111111111111:key/00000000-0000-0000-0000-000000000000"
    }
  }
  mock_resource "aws_cloudwatch_log_group" {
    defaults = {
      arn = "arn:aws:logs:eu-central-1:111111111111:log-group:mock"
    }
  }
  mock_resource "aws_db_instance" {
    defaults = {
      master_user_secret = [{ kms_key_id = "mock", secret_arn = "arn:aws:secretsmanager:eu-central-1:111111111111:secret:mock", secret_status = "active" }]
    }
  }
  mock_data "aws_partition" {
    defaults = {
      partition = "aws"
    }
  }
}

variables {
  name                        = "staging"
  vpc_cidr                    = "10.20.0.0/16"
  availability_zones          = ["eu-central-1a", "eu-central-1b"]
  nat_gateway_count           = 1
  db_instance_class           = "db.t4g.medium"
  db_allocated_storage_gb     = 50
  db_max_allocated_storage_gb = 200
  cache_node_type             = "cache.t4g.small"
  cache_node_count            = 2
}

run "running_keeps_the_full_runtime_protected" {
  assert {
    condition = output.runtime == {
      database                     = true
      database_deletion_protection = true
      database_final_snapshot      = "alotempo-staging-final"
      cache                        = true
      nat_gateways                 = 1
    }
    error_message = "A running environment has its deletion-protected database, cache and NAT gateway."
  }
}

run "hibernating_lifts_protection_and_names_the_snapshot" {
  variables {
    lifecycle_state   = "hibernating"
    database_snapshot = "alotempo-staging-hibernate-20261214"
  }

  assert {
    condition = output.runtime == {
      database                     = true
      database_deletion_protection = false
      database_final_snapshot      = "alotempo-staging-hibernate-20261214"
      cache                        = true
      nat_gateways                 = 1
    }
    error_message = "Hibernating keeps the runtime, lifts deletion protection and names the final snapshot."
  }
}

run "hibernated_removes_only_the_hourly_runtime" {
  variables {
    lifecycle_state   = "hibernated"
    database_snapshot = "alotempo-staging-hibernate-20261214"
  }

  override_data {
    target = data.aws_ecs_cluster.this[0]
    values = {
      running_tasks_count = 0
      pending_tasks_count = 0
    }
  }

  assert {
    condition = output.runtime == {
      database                     = false
      database_deletion_protection = null
      database_final_snapshot      = null
      cache                        = false
      nat_gateways                 = 0
    }
    error_message = "A hibernated environment has no database instance, cache or NAT gateway."
  }
  assert {
    condition     = output.database == null && output.cache == null
    error_message = "A hibernated environment publishes no database or cache facts."
  }
  assert {
    condition     = length(output.subnet_ids.data) == 2 && output.ecs_cluster_name != null && length(output.image_repositories) > 0
    error_message = "Network, cluster and image repositories stay while hibernated."
  }
}

run "restoring_creates_the_database_from_the_snapshot" {
  variables {
    lifecycle_state   = "running"
    database_snapshot = "alotempo-staging-hibernate-20261214"
  }

  assert {
    condition     = output.runtime.database && output.runtime.database_deletion_protection && output.runtime.cache && output.runtime.nat_gateways == 1
    error_message = "Running again brings back the protected database, cache and NAT gateway."
  }
}

run "hibernated_refuses_live_tasks" {
  command = plan

  variables {
    lifecycle_state   = "hibernated"
    database_snapshot = "alotempo-staging-hibernate-20261214"
  }

  override_data {
    target = data.aws_ecs_cluster.this[0]
    values = {
      running_tasks_count = 2
      pending_tasks_count = 0
    }
  }

  expect_failures = [terraform_data.hibernation_guard]
}

run "hibernated_needs_a_snapshot_name" {
  command = plan

  variables {
    lifecycle_state = "hibernated"
  }

  override_data {
    target = data.aws_ecs_cluster.this[0]
    values = {
      running_tasks_count = 0
      pending_tasks_count = 0
    }
  }

  expect_failures = [var.database_snapshot]
}

run "decommissioning_without_a_snapshot_discards_the_data" {
  variables {
    lifecycle_state   = "hibernating"
    database_snapshot = null
  }

  assert {
    condition     = output.runtime.database && !output.runtime.database_deletion_protection && output.runtime.database_final_snapshot == null
    error_message = "Without a snapshot name the database is unprotected and writes no final snapshot."
  }
  assert {
    condition     = output.allow_destroy
    error_message = "On the way to decommissioning, repositories and buckets may be emptied."
  }
}

run "running_never_allows_destroy" {
  assert {
    condition     = !output.allow_destroy && output.runtime.database_deletion_protection
    error_message = "A running environment keeps its protections."
  }
}
