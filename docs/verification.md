# Local verification

- PHP 8.4 and Laravel 13. SQLite and PostgreSQL 17 each passed the same 20 PHPUnit tests with 50 assertions. The five fictional retrieval queries are regression examples, not a real-world accuracy benchmark.
- A Chromium walkthrough covered login, ticket creation, draft editing, approval, missing information, adding an article, retry and handoff. The offline preview also passed a narrow-screen width check.
- Exercised the database queue in extractive mode and a Redis queue against a local HTTP fixture returning streamed Ollama-shaped JSON. The fixture checks transport and application behavior. No model weights were run and no model quality claims are made.
- Docker Compose, PHP 8.5 and hosted GitHub Actions are supplied for further verification. They were not executed for this private build.
