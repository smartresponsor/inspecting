# External Inspecting verification contract

This orchestration policy is preserved from historical Canon029, independently of repository-local tooling inspection. Its actual orchestration adoption is a separate integration concern.

`Inspecting` is the platform-owned external quality/architecture analysis engine. It is not a Composer/runtime dependency of each target repository and must not be added to a consumer merely to satisfy Canon029.

Autonomous RC verification, CanonScanning/nightly orchestration, and explicit quality-remediation tasks must consume applicable Inspecting evidence for the target repository using an evidence-first contract. A fresh persisted Inspecting report tied to the current repository fingerprint is reusable verification evidence and must not be duplicated by immediately running Inspecting again.

When fresh Inspecting evidence exists and the inspected repository fingerprint has not materially changed, downstream autonomous work reads and uses that evidence as its baseline. A new Inspecting run is required only when applicable evidence is missing or stale, or after relevant repository mutation to verify the resulting state. When an Inspecting RED report contains actionable findings, the task must remediate applicable findings within the target repository boundary and re-run Inspecting after remediation before declaring that inspection front green. Observational findings remain evidence for judgment and are not automatically hard RC blockers unless another applicable canon/gate/policy promotes them.

Absence of a direct source, Composer, or runtime reference from the target repository to `Inspecting` is expected and is not a reason to skip this external verification contour.
