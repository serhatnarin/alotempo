# Image versions come from Git (images/mirrors.json), so a version change is
# a reviewed commit that reaches production only through an approved release.
# While the environment hibernates (ADR-0051) none of its workloads exist.
locals {
  mirrors   = jsondecode(file("${path.root}/../../../../images/mirrors.json"))
  lifecycle = jsondecode(file("${path.root}/../../../lifecycle.json"))["production"]
}

module "workloads" {
  source = "../../modules/workloads"
  count  = local.lifecycle.state == "running" ? 1 : 0

  name              = "production"
  cloudflared_image = { tag = local.mirrors.cloudflared.tag, digest = local.mirrors.cloudflared.digest }
  app_image_tag     = var.app_image_tag
}

moved {
  from = module.workloads
  to   = module.workloads[0]
}
