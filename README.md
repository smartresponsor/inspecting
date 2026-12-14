# Inspecting

Inspecting is the standalone PHP quality-inspection engine for the repository ecosystem.

It is intentionally separate from Canonization and Gating:

- Canonization owns normative owner rules.
- Gating executes the Canonization rules as deterministic pass/fail enforcement.
- Inspecting detects code-quality, design, SOLID, maintainability, and architecture smells that do not need to become canon rules.

## Product boundary

Inspecting is a PHP 8.4 quality-analysis engine whose primary product runtime remains the `bin/inspecting` CLI/library surface. It owns inspection, normalization, metrics, findings, raw evidence, and report generation; it does not own business CRUD, persistence, dashboards, or SaaS application behavior.

For canonical platform integration, Inspecting also exposes a reusable Symfony bundle and a minimal standalone FrameworkBundle runtime. The Symfony shell exists for container verification, debugging, and host composition; it does not introduce HTTP controllers, routes, templates, or user-facing UI into the inspection core.

Canonical naming:

- repository: `Inspecting`
- PHP namespace: `App\\Inspecting\\`
- CLI entrypoint: `bin/inspecting`
- generated reports: `.inspecting/`

## Direction

Inspecting will orchestrate and normalize evidence from analyzers such as:

- PHPStan
- Semgrep
- Rector dry-run
- native PHP metrics and project-wide collectors
- SonarQube Community when available
- Qodana as an optional milestone calibration source



## Executable responsibility inspection

The independent `php-executable-responsibility` analyzer reports file-size
outliers under src/Command, src/Runner, src/Handler and src/Invoker. The
default review threshold is 650 physical lines; library callers may inject
a positive threshold using the analyzer constructor. Size is a review
signal, not proof of multiple responsibilities. The finding records the
location, actual size, threshold, technical role and legacy Canon014
provenance. It never executes consumer code or invokes Gating. The legacy
Gating detector remains until destination qualification and coordinated cutover.

Run: `php bin/inspecting inspect . --analyzer=php-executable-responsibility`.


## Tooling architecture inspection

Independent analyzers: php-tooling, python-tooling, typescript-tooling,
javascript-tooling. Each reports reusable types under repository-root
tool/tools/script/scripts as advisory findings, not runtime violations.
PHP retains the legacy namespaced text heuristic and stub exclusions;
Python uses isolated AST; TS/JS use independent scanners with an
Inspecting-owned TypeScript parser (5.9.3). No target code executes.
Install the parser explicitly before selected TS/JS inspection:

```sh
npm ci --prefix src/Parser/JavaScript --ignore-scripts --no-audit --no-fund
```

Python 3 and Node >=22 are required for their corresponding source
inspection when selected files exist. Missing parser, malformed Python
or ECMAScript source or invalid inventory is an analyzer failure, not a
clean report. Findings are candidates only: no runtime dependency graph
or function-only runtime classification is claimed. No Gating runtime dependency.


## Internal typed-boundary inspection

Select php-typed-boundary, python-typed-boundary, typescript-typed-boundary
or javascript-typed-boundary. Configure the target's tracked-capable
`.inspecting-typed-boundary.json` explicitly, for example:

```json
{"php":["src/Service"],"python":["src/app/service"],"typescript":["src/service"],"javascript":["src/service"]}
```

Include only applicable languages and actual internal roots. PHP legacy
role names such as Service map to src/Service. Other language roots are
copied as repository-relative paths from the corresponding old profile
fields. Absent configuration/language is unavailable, not proof of typed
contracts. Explicitly selected unavailable analyzers make the report incomplete;
implicit discovery still skips unavailable analyzers. Configured invalid/empty scope and parser failures are analyzer
errors. No automatic inference of internal scope; no target code execution.
PHP preserves the old public array/mixed return text heuristic; Python AST,
TS annotations and JS JSDoc preserve the previous explicit signature
candidates. Broad types alone do not prove violations. Missing annotations,
type checking and arbitrary alias resolution are outside this contour.


## Compatibility lifecycle inspection

Select `php-compatibility-lifecycle` to review PHP source filenames under
src/ that contain Legacy, Compatibility, Compat or Alias. The former
Canon016 detector is preserved: filenames are case-sensitive; the
case-insensitive source markers @deprecated, compatibility[-_ ]lifecycle
and removal[-_ ]condition suppress the candidate. A marker is not evidence
that a lifecycle is complete, and a name is not proof of a compatibility
surface. Findings suggest review of purpose, owner, status and removal
conditions or intentional long-term support. Missing or empty src is
allowed; invalid inventory and unreadable or oversized candidate source
produce analyzer failures. No target source is executed. This is the
legacy PHP contour only, not a cross-language lifecycle contract.

See [Industry quality review guidance](INDUSTRY_QUALITY_GUIDANCE.md) for the owner-classified former Canon012/014/015/016 topics. These are Inspecting quality concerns, not active platform Canons. Existing analyzers and limitations are unchanged.

## Failure and coverage quality analyzers

Select php-silent-failure, python-silent-failure, typescript-silent-failure,
javascript-silent-failure, php-placeholder, phpdoc-coverage,
php-test-coverage or behavioral-ui-coverage. Non-PHP failure analyzers use
explicit target configuration in `.inspecting-source-roots.json`, e.g.
`{"python":["src/app"],"typescript":["src/service"],"javascript":["src/service"]}`.
Migrate the applicable old source-root lists; absent language scope is
unavailable, invalid configured scope is an analyzer error. PHP source
scope remains src/. Existing parser provisioning requirements apply.

Coverage analyzers read persistent PHPUnit text summaries and
`var/coverage/behavioral-ui.json`; they do not run producer scripts.
They expose assessment (meets-target, review, incomplete, not-applicable)
and measured counters/percentages where available. See
[quality guidance](INDUSTRY_QUALITY_GUIDANCE.md). Findings do not certify
architecture compliance or replace the native test runner.


## Stack quality configuration analyzers

Select php-quality-tooling, gitignore-baseline, symfony-container-reuse,
php-test-tooling or behavioral-ui-test-tooling. They report quality
configuration evidence without installing dependencies, invoking target
scripts or booting a runtime. See [quality guidance](INDUSTRY_QUALITY_GUIDANCE.md)
and the preserved [external verification contract](EXTERNAL_VERIFICATION_CONTRACT.md).
