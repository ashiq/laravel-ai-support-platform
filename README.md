# Folio · AI support inbox

**Laravel 13 · PHP 8.4 · PostgreSQL · Redis · Ollama · Server-sent events**

A support agent asks whether a customer can get a renewal refund. Folio finds the policy, shows the relevant passage next to the proposed reply and waits for an agent to decide. When a question has no matching policy, the agent gets a handoff instead.

![An agent checking a renewal request against the refund policy](docs/inbox.png)

[Mobile layout](docs/mobile.png) · [Architecture and decisions](docs/architecture.md) · [HTTP contract](docs/api.md) · [Test report](docs/verification.md) · [CI](.github/workflows/quality.yml)

## Review in two minutes

1. Select Nora Ellis and choose **Draft reply**. Compare the 14-day eligibility window with the separate refund processing time in source [1]. Edit and approve the reply. Approval records a decision locally and sends no email.
2. Select Sam Rivera and choose **Draft reply**. No workshop policy exists, so the ticket goes to Handoffs.
3. Add an article titled **Custom training** containing “Custom training workshops in Austin are available in May.” Try again. The new evidence is available immediately.
4. Inspect the [worker](app/Jobs/DraftReply.php), [retriever](app/Support/Retriever.php), [stream adapter](app/Support/Writer.php) and [stale-worker test](tests/Feature/InboxTest.php).

## Run on your laptop

Use Docker Compose v2.26+, OpenSSL and a POSIX shell. From the repository root run

```sh
./bin/setup
```

Open [localhost:8000](http://localhost:8000) and sign in as `agent@example.test`. The generated password is the DEMO_PASSWORD entry in .demo.env. Keep this file private. The default extractive driver quotes passages and requires no account, API key or model. Compose runs PostgreSQL, Redis, the app and a queue worker. Stop without deleting data with `docker compose --env-file .demo.env down`.

### Native PHP alternative

Use PHP 8.4+, Composer 2 and the standard Laravel extensions plus PDO SQLite, mbstring, XML and curl. Use a clean directory. On the first run only

```sh
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
sed '/^DEMO_PASSWORD=/d' .env > .env.tmp && mv .env.tmp .env
echo "DEMO_PASSWORD=$(openssl rand -hex 12)" >> .env
php artisan migrate --seed
php artisan serve
```

Start `php artisan queue:work --sleep=1` in another terminal. Use the DEMO_PASSWORD in .env. Native mode uses SQLite and the database queue by default.

### Generate replies with a local model

Run Ollama with a chat model available on your own machine, for example `ollama pull qwen2.5:3b`. In native mode set FOLIO_DRIVER=ollama, OLLAMA_MODEL=qwen2.5:3b and OLLAMA_URL=http://127.0.0.1:11434 in .env. Restart the worker and app. For Compose set those values in .demo.env using a trusted endpoint reachable from the worker container, then rerun ./bin/setup. Within a container localhost refers to that container. Do not expose an unauthenticated model endpoint publicly.

The worker passes ticket subject, question and up to two passages to the configured endpoint. Use fictional data only. On an error the job retries once, then shows Failed. Switch back to extractive mode and restart to run without Ollama.

## Verify

Run `composer validate --strict`, `composer lint`, `node --check public/folio.js` and `composer test` after native setup. PHPUnit uses in-memory SQLite by default. Use only a disposable database for tests, since migrations rebuild tables. From a clean Compose setup run `python3 tests/smoke.py`.

This is a single-agent-per-inbox engineering demo. It has no outbound mail connector, live customer data, team sharing or hosted model dependency. Review the [production limits](docs/architecture.md) before considering deployment.

Built by **Ashiq Mustafa Shah** · [GitHub](https://github.com/ashiq)
