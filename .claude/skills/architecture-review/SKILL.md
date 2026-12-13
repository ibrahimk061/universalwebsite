---
name: architecture-review
description: Review or design BUBELLE system architecture, module boundaries, data flow, API contracts, scalability and technical trade-offs before implementation.
---

# Architecture Review Skill

When invoked:
1. Inspect the repository and the master blueprint.
2. Identify current architecture and distinguish facts from assumptions.
3. Map the request to modules, dependencies, data flow and API boundaries.
4. Evaluate at least security, performance, maintainability, SEO and delivery complexity.
5. Prefer a modular monolith over microservices for the MVP.
6. Present the recommended approach, alternatives rejected and why.
7. Include a migration/rollout plan and risks.
8. Do not modify code until the user approves a substantial architecture change.

Deliverables: architecture decision record (ADR) when a durable decision is made, updated diagrams/docs where useful, and explicit acceptance criteria.
