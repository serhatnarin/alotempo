# Image versions come from Git (images/mirrors.json), so a version change is
# a reviewed commit that reaches production only through an approved release.
locals {
  mirrors = jsondecode(file("${path.root}/../../../../images/mirrors.json"))
}

module "workloads" {
  source = "../../modules/workloads"

  name              = "production"
  cloudflared_image = { tag = local.mirrors.cloudflared.tag, digest = local.mirrors.cloudflared.digest }
  app_image_tag     = var.app_image_tag
}
