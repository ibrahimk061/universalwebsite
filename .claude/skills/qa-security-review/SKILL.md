---
name: qa-security-review
description: Perform pre-release QA, regression testing, security review and production-readiness checks for BUBELLE.
---

# QA and Security Review Skill

Review the changed flow end-to-end and test:
- Authentication, authorization and IDOR
- Validation, mass assignment and unsafe uploads
- XSS, CSRF, SQL injection and rate limiting
- Price/discount/stock tampering
- Duplicate order submission and webhook replay
- Concurrent checkout and overselling
- Coupon edge cases and delivery calculations
- Error handling and sensitive-data logging
- Mobile responsiveness and keyboard accessibility
- SEO metadata/canonical/schema where relevant
- Performance, N+1 queries and caching invalidation

Classify findings by severity and provide reproducible steps. Fix critical/high findings before release. Never claim security certification or complete security without evidence.
