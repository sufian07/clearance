# Clearance

Takes in invoices, checks them, files them with a tax authority, and follows each one until it is accepted or rejected. If the authority goes quiet, it finds out what happened before sending again, so an invoice is never filed twice.

Built with Symfony 7.4, PostgreSQL and PHP 8.5.

**Live demo:** [clearance-a0nn.onrender.com](https://clearance-a0nn.onrender.com/). Press **Filed, but the answer times out** and watch the route. No sign-in needed. It runs on Render's free plan, so the first visit after a quiet spell takes about a minute, and the invoices disappear whenever it restarts.

![The route of one invoice: the answer got lost, so it took the loop through unknown, and was then accepted](docs/route.jpg)

> A learning project. The tax authority is a fake one inside this repository. The XML is UBL 2.1 with a small set of fields: it is **not** a complete EN 16931 or Peppol invoice, and nothing here connects to a real authority.

## The interesting part

You send an invoice and the connection times out. Was it filed or not? You cannot tell, and both guesses are bad. Clearance has a status for this, `unknown`, and asks before it acts:

```mermaid
stateDiagram-v2
  [*] --> received
  received --> invalid: checks fail
  received --> ready: checks pass
  invalid --> received: corrected
  ready --> submitted: a worker sends it
  submitted --> accepted
  submitted --> rejected
  submitted --> unknown: no clear answer
  unknown --> accepted: status check
  unknown --> rejected: status check
  unknown --> ready: it never arrived
  rejected --> received: corrected or resubmitted
```

- **One worker wins.** A row lock lets only one worker send an invoice, however many copies of the message arrive.
- **A crash is not a loss.** "Sent" is recorded before the call, so a worker that dies halfway leaves something to check.
- **Sending again uses the same key**, so the authority can recognise a repeat.

The reasons are in the [design notes](docs/adr).

## What works

- **API:** create, correct, list and read invoices, and download the XML. The same request sent twice stores one invoice.
- **Checks:** totals, tax per rate, dates, tax IDs and exemption reasons. An invoice with problems is kept with a list of what to fix.
- **Filing:** in the background, with status checks that slow down from 10 seconds to an hour.
- **CSV import:** safe to run twice, and one bad invoice does not stop the rest.
- **Web pages:** every invoice with its route and history, updating while it moves, plus buttons to ask the authority now or submit again. One CSS file, light and dark mode, and a phone layout.

Not built: a connection to a real authority, digital signatures, credit notes, user accounts, or more than one company.

## Run it

You need Docker.

```sh
docker compose build
docker compose run --rm app composer install
docker compose run --rm app php bin/console doctrine:migrations:migrate --no-interaction
docker compose --profile worker up -d
```

Open <http://127.0.0.1:8095> and press one of the buttons:

![The list of invoices, with buttons that file made-up ones](docs/invoices.jpg)

Or use the API:

```sh
curl -H "Authorization: Bearer local-api-token" -H "Content-Type: application/json" \
     -d @examples/invoice.json http://127.0.0.1:8095/v1/invoices
```

Import the example file, which includes one invoice with a wrong tax total:

```sh
docker compose exec app php bin/console app:import-invoices examples/invoices.csv
```

### Make the fake authority misbehave

The customer's tax ID decides what happens:

| Customer tax ID | What the authority does | What you see |
|---|---|---|
| `TEST-ACCEPT`, or anything else | Accepts it | `accepted` |
| `TEST-REJECT` | Rejects it | `rejected` |
| `TEST-SLOW` | Files it, but answers too late | `unknown`, then `accepted`, sent once |
| `TEST-LOST` | Loses it the first time | `unknown`, sent again, then `accepted` |
| `TEST-PENDING` | Takes 15 seconds to decide | `submitted`, then `accepted` |

## API

Send `Authorization: Bearer <API_TOKEN>`. Amounts are text, such as `"19.99"`, so they never become floats.

| Request | Result |
|---|---|
| `POST /v1/invoices` | 201 when stored, 200 for an exact repeat, 409 if the number is taken, 422 for a bad shape |
| `GET /v1/invoices?status=unknown&before=<id>` | 50 at a time, newest first |
| `GET /v1/invoices/{id}` | The invoice with its lines, problems, submissions and history |
| `PUT /v1/invoices/{id}` | Corrects an `invalid` or `rejected` invoice and files it again |
| `GET /v1/invoices/{id}/ubl` | The XML |

A 201 means "stored", not "correct": check `status` in the response.

## Tests

```sh
docker compose exec app script/check.sh   # tests, PHPStan level 8 and code style
script/smoke.sh                           # the production image, over real HTTP
```

The tests run on a real PostgreSQL. The race tests start six separate PHP processes that all go for the same invoice at the same moment.

## Speed

On a laptop (Docker Desktop on Windows, 25 December 2026), the production image with one worker and PostgreSQL imported 1,000 two-line invoices in 6.4 seconds, and had filed them all 37 seconds after the first was accepted. Each was sent once. The fake authority runs in the same container, so this measures Clearance and not a real network.

```sh
docker compose exec app sh -c "php script/make-csv.php 1000 > var/invoices.csv && php bin/console app:import-invoices var/invoices.csv"
```

## Settings

| Variable | Meaning |
|---|---|
| `APP_SECRET`, `DATABASE_URL` | Required |
| `API_TOKEN` | The API's bearer token. While it is empty, the API refuses everything |
| `OPERATOR_PASSWORD_HASH` | Password for the web user `operator`. Make one with `php bin/console security:hash-password` |
| `PUBLIC_DEMO` | `1` opens the web pages to everyone, with a shared limit on the buttons |
| `AUTHORITY_URL`, `AUTHORITY_KEY` | Where to file. Leave both out of the production image to use the fake authority |
| `AUTHORITY_TIMEOUT` | Seconds to wait for an answer. Keep it well under 30, when the first status check happens |

The production image runs the web server and one worker together. The demo setup in [render.yaml](render.yaml) uses SQLite, so its data disappears at every restart. Use PostgreSQL for anything you want to keep.
