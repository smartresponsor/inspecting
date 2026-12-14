# Industry quality review guidance

Owner classification: these four former Canon identities are industry quality topics, not active platform-specific architecture requirements. The following historical guidance preserves their original intent for contextual inspection. Findings are review evidence, not mandatory platform PASS/FAIL verdicts. The detector limitations and genuine exceptions matter; a clean heuristic report is not proof of full quality.

## Typed internal contracts (historical Canon012)

Independent analyzers: php-typed-boundary, python-typed-boundary, typescript-typed-boundary, javascript-typed-boundary.

### Recommended practice

Dynamic external or framework data may enter as arrays or mixed values at a real boundary, but meaningful application contracts must be translated into typed DTOs, value objects, enums, entities, or other explicit typed structures before they become stable internal API.

### Review concern

Do not use `array<string, mixed>`, unshaped arrays, or `mixed` as the normal long-lived contract between application services when the structure has stable business meaning. In Python, equivalent broad dynamic annotations (such as `Any`, `object`, a bare mapping/container, or a mapping with an unrestricted value type) on stable internal signatures require the same architectural review.

### Rationale

Static analysis can validate declared types; this canon decides where architectural typing is required and prevents transport/config shapes from leaking through the application.

### Legitimate exceptions

Configuration readers, decoded external payloads, framework metadata, generic serialization infrastructure, and intentionally dynamic extension points may remain dynamic at their boundary.


## Executable responsibility (historical Canon014)

Independent analyzers: php-executable-responsibility.

### Recommended practice

Commands, runners, handlers, invokers, and similar executable entry objects may orchestrate a workflow, but stable subordinate technical responsibilities must be delegated to typed collaborators.

### Review concern

Do not let one executable object simultaneously own unrelated parsing, persistence, validation, policy, report formatting, transport, retry, and filesystem implementation merely because it is the entry point.

### Rationale

Orchestration is a legitimate responsibility. Accumulating unrelated implementation roles creates a procedural monolith and defeats the role-first architecture.

### Legitimate exceptions

Small cohesive executable objects may directly perform trivial local transformations when extracting a collaborator would add no stable responsibility or reusable concept.


## Tooling organization (historical Canon015)

Independent analyzers: php-tooling, python-tooling, typescript-tooling, javascript-tooling.

### Recommended practice

Temporary migration, maintenance, and repository tooling may live outside `src/`, but stable reusable runtime/business behavior belongs in the corresponding typed `src/<Role>/...` tree.

### Review concern

Do not keep persistent parsers, resolvers, repositories, policies, domain/application services, or other reusable runtime classes under `tool/`, `tools/`, `script/`, or equivalent utility roots as an alternative architecture.

### Rationale

Tool roots have weaker lifecycle and dependency contracts. Allowing stable application logic to accumulate there creates an ungoverned second source tree.

### Legitimate exceptions

One-shot migration helpers, repository automation, build/release scripts, diagnostics, generators, and maintenance entry scripts may remain tooling when their implementation is genuinely tooling-specific.


## Compatibility lifecycle (historical Canon016)

Independent analyzers: php-compatibility-lifecycle.

### Recommended practice

A legacy alias, deprecated API, compatibility wrapper, transitional mapping, or migration bridge must state why it exists and the condition under which it is removed.

### Review concern

Do not preserve duplicate old/new architecture indefinitely without an explicit compatibility purpose, deprecation signal, migration owner, or removal condition.

### Rationale

Unbounded compatibility turns a migration into permanent dual architecture and makes both contracts appear equally canonical.

### Legitimate exceptions

Long-lived public backward compatibility may remain when it is an intentional supported product contract; it still requires explicit status and ownership rather than accidental survival.

## Evidence limitations

Typed-boundary checks require declared internal roots; PHP checks use the legacy text heuristic and other languages use explicit AST annotations. Executable size is only an outlier signal. Tooling declaration candidates do not prove runtime use. Compatibility filenames and markers do not prove lifecycle completeness. Missing or invalid configured inspection evidence remains an inspection error. See the README for analyzer selection and parser provisioning.

## Failure observability and production readiness (historical Canon011/013)

Inspecting owns independent php-silent-failure, python-silent-failure,
typescript-silent-failure, javascript-silent-failure and php-placeholder
analyzers. Empty/inert handlers and explicit not-implemented exceptions are
high-severity findings; empty fallback values, syntactic catch callbacks,
TODO/FIXME markers require contextual review. Legitimate documented optional
fallbacks, fixtures and intentionally non-production stubs are not proof
of defects. PHP uses AST for empty catches (including comment-only bodies);
the previous PHP fallback and placeholder text contours remain heuristics.
Non-PHP checks require explicit source roots and independent native AST
scanners. No target code is executed. This is quality evidence, not a
platform architecture verdict.

## Documentation and testing metrics (historical Canon031/040/042)

- phpdoc-coverage: independently review class and contract-method coverage
  against 70%. Attached AST DocBlocks replace the old overmatching regex;
  named class-like types and nontrivial public/protected methods are counted.
  Private helpers, magic methods and conventional accessors remain excluded.
  The old five-word/30-character minimum and placeholder classification remain.
- php-test-coverage: use standard PHPUnit line/method/branch counts, with
  targets 80/80/70 percent and high-debt thresholds 50/50/40.
- behavioral-ui-coverage: use explicit eligible/covered inventories for
  functional, behavioral, UI and critical workflow coverage; targets
  80/80/70/100, high-debt thresholds 50/50/40/100. Preserve the original
  Enveloping exception and declared repository-script provenance.
  The producer remains responsible for the accuracy of the inventory.

Measurements return counters and assessment metrics. Missing, stale or
invalid evidence produces an incomplete-evidence finding rather than an
invented coverage percentage. Explicit non-applicability is separate.
Targets and high-debt labels are review/remediation guidance. Test execution,
formatting and mandatory tooling contracts remain independent concerns.


## Stack quality configuration (historical Canon029/034/035/039/041)

- php-quality-tooling: declared PHP-CS-Fixer and PHPStan development dependencies, repository configurations and Composer execution paths.
- gitignore-baseline: recognized stack-generated and local noise categories, including Node dependencies when package.json exists. Missing .gitignore is a high-severity finding. Comments and negated lines do not count; substring candidates do not establish effective Git ignore behavior or prove generated files are untracked.
- symfony-container-reuse: normal requests should reuse the stable compiled container. Review known invalidation tokens, dev/debug kernel construction, request/time-dependent cache identity and custom container class overrides. Scan src/, public/ and an existing app/Kernel.php; maintenance tooling is outside this contour. Text candidates do not prove request-path execution. A separately controlled two-request probe can validate actual reuse.
- php-test-tooling: PHPUnit dev dependency, repository config, explicit src coverage population, inclusion of uncovered files, branch/path instrumentation and persistent text summary.
- behavioral-ui-test-tooling: Symfony application-test capabilities (packed or unpacked), Panther, local Playwright and execution configuration. Headless Enveloping exception preserved.

These analyzers inspect declarations and recognized source patterns, not actual successful tool execution. Missing or invalid configurations are review/incomplete evidence findings rather than architecture violations. Native test/format/static analysis scripts continue to run independently; removing a Canon does not remove those scripts.
