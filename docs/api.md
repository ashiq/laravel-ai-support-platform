# Session HTTP contract

Use same-origin cookies, Accept application/json, and a current X-CSRF-TOKEN from the HTML meta tag for every write. Reload the page after login to refresh the token. The [smoke test](../tests/smoke.py) gives a complete example.

| Method and path | Payload | Result |
|---|---|---|
| POST /session | email, password | 204 with rotated session |
| DELETE /session | none | 204 |
| GET /inbox | none | tickets, articles and driver |
| POST /tickets | customer, subject, question | id |
| POST /articles | title, body | 204 |
| POST /tickets/{id}/draft | revision | next revision |
| GET /tickets/{id}/events | none | text/event-stream with ticket JSON snapshots |
| POST /tickets/{id}/escalate | revision | next revision |
| POST /tickets/{id}/approve | revision, reply | next revision |

Statuses are open, drafting, review, escalated, failed and approved. Only review is approvable. Approved is terminal. Use the latest integer revision, initially zero. Sources are a JSON-encoded list containing title, excerpt and score. Error responses include 401 for a missing session, 404 for inaccessible tickets, 409 for invalid transitions or stale revisions, 419 for expired CSRF tokens, 422 for invalid input and 429 for throttling.
