# Web platform with and without a database (ADR-0051): while the environment
# hibernates it publishes no database facts and grants no database access.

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
  mock_data "aws_partition" {
    defaults = {
      partition = "aws"
    }
  }
  mock_data "aws_iam_policy" {
    defaults = {
      arn = "arn:aws:iam::111111111111:policy/alotempo/alotempo-workload-boundary"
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
  mock_resource "aws_iam_role" {
    defaults = {
      arn = "arn:aws:iam::111111111111:role/alotempo/mock"
    }
  }
}

variables {
  name    = "staging"
  app_url = "https://staging.alotempo.com"
  email = {
    identity_arn           = "arn:aws:ses:eu-central-1:111111111111:identity/notify.staging.alotempo.com"
    configuration_set_arn  = "arn:aws:ses:eu-central-1:111111111111:configuration-set/alotempo-staging"
    configuration_set_name = "alotempo-staging"
    from_address           = "no-reply@notify.staging.alotempo.com"
  }
  database_admin_sign_in = "iam"
}

run "with_a_database" {
  variables {
    database = {
      endpoint          = "alotempo-staging.example.eu-central-1.rds.amazonaws.com"
      port              = 5432
      master_username   = "alotempo_admin"
      master_secret_arn = "arn:aws:secretsmanager:eu-central-1:111111111111:secret:mock"
      resource_id       = "db-MOCK"
      security_group_id = "sg-0123456789abcdef0"
      kms_key_arn       = "arn:aws:kms:eu-central-1:111111111111:key/00000000-0000-0000-0000-000000000001"
    }
  }

  assert {
    condition     = contains(keys(aws_ssm_parameter.platform), "database/host") && length(aws_iam_role_policy.migrate_task) == 1
    error_message = "With a database the platform publishes its facts and the migration task may connect."
  }
}

run "hibernated_without_a_database" {
  variables {
    database = null
  }

  assert {
    condition     = length([for k in keys(aws_ssm_parameter.platform) : k if startswith(k, "database/")]) == 0
    error_message = "A hibernated environment publishes no database facts."
  }
  assert {
    condition     = length(aws_iam_role_policy.migrate_task) == 0
    error_message = "Without a database the migration task role holds no permissions."
  }
  assert {
    condition     = contains(keys(aws_ssm_parameter.platform), "web/app-key-param") && aws_ssm_parameter.app_key.name != null
    error_message = "The application key and its fact stay while hibernated."
  }
}
