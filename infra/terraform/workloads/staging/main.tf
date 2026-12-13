# Image versions come from Git (images/mirrors.json), so a version change is
# a reviewed commit that reaches production only through an approved release.
locals {
  mirrors = jsondecode(file("${path.root}/../../../../images/mirrors.json"))
}

module "workloads" {
  source = "../../modules/workloads"

  name              = "staging"
  cloudflared_image = { tag = local.mirrors.cloudflared.tag, digest = local.mirrors.cloudflared.digest }
  app_image_tag     = var.app_image_tag
  # CI runs as the management-account role; the migration runner enters
  # staging through the same deploy role as the provider.
  run_task_role_arn = "arn:aws:iam::${local.account_id}:role/${var.deploy_role_name}"
}
