-- Routing data for the end-to-end call test (test_call_control.py): one
-- tenant with a queue, one available agent in it, an inbound number routed
-- to the queue and an outbound allow-list. Runs as the schema owner, which
-- is bound by forced row-level security like every role, so the tenant is
-- bound first. Throwaway values for a throwaway database.
\set ON_ERROR_STOP on
BEGIN;
\o /dev/null
SELECT set_config('app.tenant_id', '0194a3b2-7c1d-7e00-8000-0000000000e2', true);
\o
INSERT INTO tenants (id, slug, name, created_at, updated_at)
VALUES ('0194a3b2-7c1d-7e00-8000-0000000000e2', 'e2e', 'End-to-end Contact Centre', now(), now());
INSERT INTO users (id, name, email, password, created_at, updated_at)
VALUES ('0194a3b2-7c1d-7e00-8000-00000000a9e1', 'Agent One', 'agent-one@e2e.invalid', '!', now(), now());
INSERT INTO call_queues (id, tenant_id, name, ring_timeout_seconds, created_at, updated_at)
VALUES ('0194a3b2-7c1d-7e00-8000-00000000c0e1', '0194a3b2-7c1d-7e00-8000-0000000000e2', 'Sales', 10, now(), now());
INSERT INTO call_queue_members (tenant_id, queue_id, user_id)
VALUES ('0194a3b2-7c1d-7e00-8000-0000000000e2', '0194a3b2-7c1d-7e00-8000-00000000c0e1', '0194a3b2-7c1d-7e00-8000-00000000a9e1');
INSERT INTO phone_numbers (id, tenant_id, e164, carrier_route_set, inbound_queue_id, is_default_caller_id, created_at, updated_at)
VALUES ('0194a3b2-7c1d-7e00-8000-00000000b0e1', '0194a3b2-7c1d-7e00-8000-0000000000e2', '+442071234567', 100,
        '0194a3b2-7c1d-7e00-8000-00000000c0e1', true, now(), now());
INSERT INTO outbound_dial_prefixes (id, tenant_id, prefix)
VALUES ('0194a3b2-7c1d-7e00-8000-00000000d0e1', '0194a3b2-7c1d-7e00-8000-0000000000e2', '+90');
INSERT INTO agent_states (user_id, tenant_id, status)
VALUES ('0194a3b2-7c1d-7e00-8000-00000000a9e1', '0194a3b2-7c1d-7e00-8000-0000000000e2', 'available');
COMMIT;
