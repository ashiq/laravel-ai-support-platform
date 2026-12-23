# How a reply moves through Folio

```mermaid
flowchart TD
 A[Authenticated inbox] --> B[Lock ticket and increment revision]
 B --> C[Queue after commit]
 C --> D[Retrieve agent-owned passages]
 D -->|No match| H[Human handoff]
 D -->|Evidence| E[Ollama or extractive writer]
 E --> F[Revision-checked draft snapshots]
 F -->|Missing or invalid citation| H
 F -->|Server-sent events| G[Agent review]
 G --> I[Save decision in transaction]
```

## Decisions and trade-offs

- **Lexical retrieval.** Split article bodies into 700-character passages. Each distinct query term in the title adds two points and each body match adds one. Keep at most two passages with at least three points and at least 75% of the leader's score. The rule is explainable for short, English-language policy text. It misses paraphrases, can split a sentence and scans the whole agent corpus. Use a labeled evaluation set before changing thresholds or introducing embeddings.
- **Isolation.** An agent owns tickets and articles. The controller scopes reads and updates to the authenticated account. The worker derives the owner from the ticket. Neither the client nor the model chooses an account. Session routes use CSRF middleware.
- **Concurrency.** A write locks the ticket and checks its revision. A queued job carries only the ticket ID and revision. A handoff advances the revision, invalidating late writes. An approval saves the final text and decision atomically. A unique ticket constraint prevents a second approval. The decision is internal, with no outbound side effect.
- **Streaming.** The worker parses newline-delimited model JSON and periodically saves partial text. The browser receives server-sent snapshots at up to four per second and reconnects after a ten-second window. Snapshots let a reopened page catch up. Polling the database and holding a PHP worker per connection suit a small demo. At scale, use a dedicated stream service, backpressure, and indexed search.
- **Trust.** The model has no tools. Citation checks validate reference numbers, not the truth of the answer. A human must review every claim. Model errors clear failed drafts. Empty retrieval, missing references and invalid reference numbers trigger a handoff. Handoff also cancels a stuck draft.
- **Before deployment.** Add organization roles, data retention and redaction, authentication lifecycle, distributed rate limits, queue monitoring, production web workers, TLS, an evidence quality benchmark and real delivery integration with audited, idempotent sends. The bundled server and seeded login are for local review.
