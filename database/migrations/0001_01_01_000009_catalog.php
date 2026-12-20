<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE scholarship_providers (
 id bigserial PRIMARY KEY, registry_key text UNIQUE NOT NULL, name text NOT NULL,
 provider_type_id bigint NOT NULL REFERENCES provider_types,
 approval text NOT NULL DEFAULT 'pending' CHECK(approval IN ('pending','approved','suspended','revoked')),
 valid_until timestamptz
);
CREATE TABLE scholarship_sources (
 id bigserial PRIMARY KEY, provider_id bigint NOT NULL REFERENCES scholarship_providers,
 official_url text NOT NULL, approval text NOT NULL DEFAULT 'pending' CHECK(approval IN ('discovered','pending','approved','suspended','revoked')),
 valid_until timestamptz, UNIQUE(provider_id,official_url)
);
CREATE TABLE source_snapshots (
 id bigserial PRIMARY KEY, source_id bigint NOT NULL REFERENCES scholarship_sources,
 original_url text NOT NULL, passage text NOT NULL CHECK(trim(passage)<>''), content_hash text NOT NULL,
 observed_at timestamptz NOT NULL, UNIQUE(source_id,content_hash,observed_at)
);
CREATE TABLE scholarship_programs (
 id bigserial PRIMARY KEY, provider_id bigint NOT NULL REFERENCES scholarship_providers,
 program_key text NOT NULL, UNIQUE(provider_id,program_key)
);
CREATE TABLE scholarships (
 id bigserial PRIMARY KEY, program_id bigint NOT NULL REFERENCES scholarship_programs,
 cycle text NOT NULL CHECK(trim(cycle)<>''), slug text UNIQUE NOT NULL CHECK(slug ~ '^[a-z0-9-]+$'),
 UNIQUE(program_id,cycle)
);
CREATE TABLE scholarship_revisions (
 id bigserial PRIMARY KEY, scholarship_id bigint NOT NULL REFERENCES scholarships,
 revision_number integer NOT NULL CHECK(revision_number>0), snapshot_id bigint NOT NULL REFERENCES source_snapshots,
 title text NOT NULL CHECK(trim(title)<>''), summary text NOT NULL, description text NOT NULL,
 eligibility text, benefits text, instructions text, reason text NOT NULL, created_at timestamptz NOT NULL,
 opens_on date, deadline_date date, deadline_at timestamptz, confirmed_open boolean,
 CHECK(num_nonnulls(deadline_date,deadline_at)<=1),
 CHECK(opens_on<=coalesce(deadline_date,(deadline_at AT TIME ZONE 'Asia/Manila')::date)),
 UNIQUE(scholarship_id,revision_number)
);
CREATE INDEX revisions_snapshot ON scholarship_revisions(snapshot_id);
CREATE TABLE publication_state (
 scholarship_id bigint PRIMARY KEY REFERENCES scholarships, revision_number int NOT NULL,
 status text NOT NULL DEFAULT 'draft' CHECK(status IN ('draft','published','unpublished','archived')),
 published_at timestamptz, CHECK(status<>'published' OR published_at IS NOT NULL),
 FOREIGN KEY(scholarship_id,revision_number) REFERENCES scholarship_revisions(scholarship_id,revision_number)
);
CREATE INDEX published_recent ON publication_state(published_at DESC,scholarship_id) WHERE status='published';
CREATE TABLE scholarship_verification_records (
 id bigserial PRIMARY KEY, revision_id bigint NOT NULL REFERENCES scholarship_revisions,
 reviewer_id bigint REFERENCES users, method text NOT NULL CHECK(method IN ('automatic','human')),
 status text NOT NULL CHECK(status IN ('pending','verified','recheck','quarantined','rejected')),
 checked_at timestamptz NOT NULL, expires_at timestamptz NOT NULL CHECK(expires_at>checked_at),
 CHECK((method='human')=(reviewer_id IS NOT NULL))
);
CREATE INDEX verification_latest ON scholarship_verification_records(revision_id,checked_at DESC,id DESC);
CREATE TABLE scholarship_links (
 id bigserial PRIMARY KEY, revision_id bigint NOT NULL REFERENCES scholarship_revisions,
 purpose text NOT NULL CHECK(purpose IN ('source','application')), original_url text NOT NULL, final_url text,
 health text NOT NULL DEFAULT 'unchecked' CHECK(health IN ('unchecked','operational','unavailable','broken','suspicious','blocked')),
 checked_at timestamptz, valid_until timestamptz, UNIQUE(revision_id,purpose)
);
CREATE TABLE approved_application_destinations (
 link_id bigint PRIMARY KEY REFERENCES scholarship_links, exact_url text NOT NULL, approved_by bigint NOT NULL REFERENCES users,
 approved_at timestamptz NOT NULL, expires_at timestamptz NOT NULL CHECK(expires_at>approved_at), revoked_at timestamptz
);
CREATE TABLE scholarship_risk_findings (
 id bigserial PRIMARY KEY, scholarship_id bigint NOT NULL REFERENCES scholarships, reason text NOT NULL,
 severity text NOT NULL CHECK(severity IN ('info','investigate','blocking')), detected_at timestamptz NOT NULL, resolved_at timestamptz
);
CREATE INDEX unresolved_risks ON scholarship_risk_findings(scholarship_id) WHERE resolved_at IS NULL;
CREATE TABLE revision_levels (revision_id bigint REFERENCES scholarship_revisions, value_id bigint REFERENCES education_levels, PRIMARY KEY(revision_id,value_id));
CREATE INDEX levels_lookup ON revision_levels(value_id,revision_id);
CREATE TABLE revision_categories (revision_id bigint REFERENCES scholarship_revisions, value_id bigint REFERENCES scholarship_categories, PRIMARY KEY(revision_id,value_id));
CREATE INDEX categories_lookup ON revision_categories(value_id,revision_id);
CREATE TABLE revision_regions (revision_id bigint REFERENCES scholarship_revisions, value_id bigint REFERENCES regions, PRIMARY KEY(revision_id,value_id));
CREATE INDEX regions_lookup ON revision_regions(value_id,revision_id);
CREATE TABLE revision_coverage (revision_id bigint REFERENCES scholarship_revisions, value_id bigint REFERENCES coverage_types, PRIMARY KEY(revision_id,value_id));
CREATE INDEX coverage_lookup ON revision_coverage(value_id,revision_id);
CREATE TABLE revision_programs (revision_id bigint REFERENCES scholarship_revisions, program text CHECK(trim(program)<>''), PRIMARY KEY(revision_id,program));
CREATE TABLE revision_requirements (revision_id bigint REFERENCES scholarship_revisions, requirement text CHECK(trim(requirement)<>''), PRIMARY KEY(revision_id,requirement));
CREATE TABLE eligibility_rules (
 revision_id bigint REFERENCES scholarship_revisions, node int CHECK(node>0), parent int, PRIMARY KEY(revision_id,node),
 FOREIGN KEY(revision_id,parent) REFERENCES eligibility_rules(revision_id,node),
 CHECK(parent<node), operation text NOT NULL CHECK(operation IN ('and','or','not','eq','gte','lte','clarify')),
 field text, operand text, original text NOT NULL,
 CHECK((operation IN ('and','or','not','clarify') AND field IS NULL AND operand IS NULL)
 OR (operation IN ('eq','gte','lte') AND field IS NOT NULL AND operand IS NOT NULL))
);
CREATE UNIQUE INDEX one_rule_root ON eligibility_rules(revision_id) WHERE parent IS NULL;
SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE eligibility_rules, revision_requirements, revision_programs, revision_coverage, revision_regions, revision_categories, revision_levels, scholarship_risk_findings, approved_application_destinations, scholarship_links, scholarship_verification_records, publication_state, scholarship_revisions, scholarships, scholarship_programs, source_snapshots, scholarship_sources, scholarship_providers');
    }
};
