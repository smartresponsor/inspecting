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
