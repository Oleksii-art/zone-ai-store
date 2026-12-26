# Security design and deployment boundaries

## Implemented controls

- Argon2id password hashes, random initial passwords, no public password hash fields.
- Server-side role and conversation ownership checks; public signup always creates a customer.
- Strict cookie-only sessions, session ID regeneration on login/logout, 30-minute idle timeout, HttpOnly and SameSite=Strict; Secure cookies and HTTPS requirement in production mode.
- CSRF token for every mutating API call, including login and registration.
- Bounded JSON input, UTF-8 validation, integer cents, stock checks, server-calculated order totals.
- Text-only DOM rendering, no innerHTML or eval, CSP, nosniff, frame denial and no external script imports.
- Persistent IP-based rate limits on sensitive writes, fixed HTTPS model endpoint with TLS verification, no redirects or model write tools.
- Separate public web root, explicit local routing allowlist, private file permissions, file locks and atomic replacement.
- Environment secrets and runtime storage ignored by Git.

## Threat model and residual risks

Local portfolio MVP, single trusted machine, test users only. No claim of absolute security. Model prompt injection and hallucination remain possible: the fixed policy is guidance, not a security boundary. Never grant the model authorization or direct mutation tools. Review all summaries against transcripts. Offline intent detection uses heuristics and can misclassify ambiguous language. Local files are not encrypted at rest. IP-only limits are not distributed or account-based and can be bypassed by distributed clients. No MFA, account verification, password reset, full audit trail, backups, retention controls, security scanning or independent penetration test. No payment processing. API requests block while model inference runs; concurrency, denial-of-service protections and browser accessibility need further testing.

Before public deployment: use a maintained PHP runtime and HTTPS reverse proxy with trusted configuration, PHP-FPM, strict public document root and deny dotfiles, database-backed transactions, dedicated session/rate-limit storage, per-account throttling, MFA for staff, encrypted backups, secret rotation, privacy controls, monitoring and security review. Do not expose PHP's built-in development server to the internet. Do not trust proxy headers unless the proxy is explicitly configured. Never deploy demo credentials or real customer data from this repository.
