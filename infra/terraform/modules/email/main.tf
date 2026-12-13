# Outbound e-mail for platform messages (invitations, password resets),
# ADR-0040. Amazon SES in the environment's account, a dedicated sending
# subdomain authenticated with DKIM (2048-bit), an aligned custom MAIL FROM
# and its own DMARC reject policy. TLS is required towards receivers;
# bounces and complaints suppress the address automatically.

data "aws_region" "current" {}

locals {
  identifier       = "alotempo-${var.name}"
  mail_from_domain = "bounce.${var.domain}"
}

resource "aws_sesv2_configuration_set" "this" {
  configuration_set_name = "${local.identifier}-platform"

  delivery_options {
    tls_policy = "REQUIRE"
  }

  reputation_options {
    reputation_metrics_enabled = true
  }

  sending_options {
    sending_enabled = true
  }

  suppression_options {
    suppressed_reasons = ["BOUNCE", "COMPLAINT"]
  }
}

resource "aws_sesv2_email_identity" "domain" {
  email_identity         = var.domain
  configuration_set_name = aws_sesv2_configuration_set.this.configuration_set_name

  dkim_signing_attributes {
    next_signing_key_length = "RSA_2048_BIT"
  }
}

resource "aws_sesv2_email_identity_mail_from_attributes" "domain" {
  email_identity         = aws_sesv2_email_identity.domain.email_identity
  mail_from_domain       = local.mail_from_domain
  behavior_on_mx_failure = "REJECT_MESSAGE"
}

# --- DNS in the alotempo.com zone (never proxied: mail records) --------------------
resource "cloudflare_dns_record" "dkim" {
  count   = 3
  zone_id = var.cloudflare_zone_id
  name    = "${aws_sesv2_email_identity.domain.dkim_signing_attributes[0].tokens[count.index]}._domainkey.${var.domain}"
  type    = "CNAME"
  content = "${aws_sesv2_email_identity.domain.dkim_signing_attributes[0].tokens[count.index]}.dkim.amazonses.com"
  proxied = false
  ttl     = 3600
  comment = "alotempo ${var.name} SES DKIM key ${count.index + 1} (Terraform-managed)"
}

resource "cloudflare_dns_record" "mail_from_mx" {
  zone_id  = var.cloudflare_zone_id
  name     = local.mail_from_domain
  type     = "MX"
  content  = "feedback-smtp.${data.aws_region.current.region}.amazonses.com"
  priority = 10
  ttl      = 3600
  comment  = "alotempo ${var.name} SES bounce handling (Terraform-managed)"
}

resource "cloudflare_dns_record" "mail_from_spf" {
  zone_id = var.cloudflare_zone_id
  name    = local.mail_from_domain
  type    = "TXT"
  content = "\"v=spf1 include:amazonses.com -all\""
  ttl     = 3600
  comment = "alotempo ${var.name} SES envelope sender SPF (Terraform-managed)"
}

# The sending domain receives no mail.
resource "cloudflare_dns_record" "null_mx" {
  zone_id  = var.cloudflare_zone_id
  name     = var.domain
  type     = "MX"
  content  = "."
  priority = 0
  ttl      = 3600
  comment  = "alotempo ${var.name} sending domain accepts no mail (RFC 7505, Terraform-managed)"
}

resource "cloudflare_dns_record" "dmarc" {
  zone_id = var.cloudflare_zone_id
  name    = "_dmarc.${var.domain}"
  type    = "TXT"
  content = "\"v=DMARC1; p=reject; adkim=s; aspf=r; pct=100\""
  ttl     = 3600
  comment = "alotempo ${var.name} sending domain DMARC (Terraform-managed)"
}
