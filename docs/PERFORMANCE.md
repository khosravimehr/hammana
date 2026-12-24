# hammana: performance review (Phase 8)

This review measured the app on a synthetic dataset of 5,030 users, fixed what the measurements showed, and load-tested the result under concurrency. Every number below was measured. The dataset:
- 5,000 complete member profiles with answers and attributes, 70% identity-verified;
- 4,000 introduction requests;
- 100,000 audit log rows.

## 1. How to reproduce

```bash
# Separate database: never run the perf seed against real data (it refuses outside local/testing).
mysql -e "CREATE DATABASE zaryab_perf CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
DB_DATABASE=zaryab_perf php artisan migrate:fresh --seed
DB_DATABASE=zaryab_perf php artisan zaryab:perf-seed --members=5000 --introductions=4000 --audit=100000
DB_DATABASE=zaryab_perf php artisan zaryab:benchmark --runs=3               # page timings and query counts
DB_DATABASE=zaryab_perf php artisan zaryab:benchmark --only=discover --slow=5 # plus the slowest queries
```

`zaryab:benchmark` renders real pages through the HTTP kernel, signed in as a synthetic member and as the demo super admin, and reports the median time and the query count for each. Its times are in-process: no web server, no OPcache, on a Windows development laptop. Compare runs against each other; the absolute numbers are not production figures. §4 shows production-like numbers.

## 2. Findings and fixes

| # | Finding (how it was found) | Fix |
|---|---|---|
| 1 | **Compatibility scoring read Eloquent attributes in the hot loop.** One cold discovery search scores up to 600 pairs × 10 rules × 2 directions, about 70,000 reads, including two enum casts each. (Benchmark: cold discovery 930 ms, mostly PHP.) | `CompatibilityEngine::compile()` turns the rules into plain arrays once per search. |
| 2 | **Answers and attributes were loaded through a join on the question key.** MySQL drove the plan from `questions` and scanned every answer to those questions: 35,000 rows for 600 candidates, 88 ms. (EXPLAIN) | `MatchingDataLoader` resolves the ids first, then reads through the existing `(user_id, question_id)` unique index: 25 ms. |
| 3 | **The eligibility query was driven from the member-role rows.** MySQL built a temporary table over every member and sorted it. (EXPLAIN: 47–50 ms, growing with membership) | `DiscoveryService::candidateIds()` runs in two steps with the same result: an ordered scan of the profile pool, then role, restriction and block checks on each batch of ids. A new index `users(status, last_login_at, id)` turns the scan into a backward index scan that stops at the candidate cap. Now about 19 ms, and it no longer grows with total membership. |
| 4 | **Admin dashboard figures.** Five separate counts scanned the member set; the verified count pulled about 3,500 rows into PHP to count them; "recent members" sorted every member. (Benchmark: 208 ms; slowest queries 39, 19 and 18 ms) | One aggregate pass for the status counts; a subquery count with a new covering index `identity_verifications(status, user_id, service)` (5 ms); recent members read from the role index. Now 121 ms. |
| 5 | **The audit log counted the whole table on every page view** (18 ms at 100,000 rows, and the table only grows). | Simple pagination (previous/next) for the audit log. |
| 6 | **Deadlocks under real concurrency.** The new multi-process tests (`tests/Concurrency`) made 6 of 8 simultaneous wallet or credit spends fail with SQLSTATE 40001. `account()` and `wallet()` ran `INSERT IGNORE` on the existing row inside the transaction, which takes a shared lock that then had to be upgraded to `FOR UPDATE`. | Lock the existing row first and create it only when missing. Money transactions also retry up to 3 times on a deadlock. All 5 concurrency tests now pass repeatedly. |
| 7 | **`/up` gave false failures under concurrent load.** The cache probe wrote and read one shared key. (Load test) | Each probe uses its own key. |
| 8 | **The threaded web server lost `.env` values between requests** on the Windows Apache used for the load test. This is the documented reason for caching config. | Production runs `php artisan optimize` in `deploy.sh`. `zaryab:doctor` warns when caches are not built. |

## 3. Page benchmark (in-process, 5,030 users, median of 3 runs)

| Page | Before | After | Queries |
|---|---:|---:|---:|
| Discover, cold (no cached compatibility, 600 candidates) | 931 ms | 394 ms | 31 |
| Discover, warm | 165 ms | 131 ms | 24 |
| Discover, newest + filters | 170 ms | 131 ms | 24 |
| Member dashboard | 61 ms | 60 ms | 30 |
| Member profile page | — | 78 ms | 45 |
| Requests / Messages / Credits | 36 / 37 / 39 ms | 35 / 33 / 37 ms | 11–12 |
| Admin dashboard (30 / 90 days) | 209 / 232 ms | 121 / 142 ms | 45 |
| Admin members list / search | 47 / 62 ms | 44 / 52 ms | 5 |
| Admin member page | 127 ms | 101 ms | 27 |
| Admin audit log (100,000 rows) | 69 ms | 41 ms | 5 |
| Admin introductions | 81 ms | 73 ms | 7 |

The member profile page had a broken benchmark step before the fixes, so there is no "before" figure. About 40–60 ms of every page is framework and Blade rendering without OPcache on this machine; production with OPcache is faster.

## 4. Load test (concurrent, production-like)

Setup:
- Apache 2.4 with 32 worker threads, PHP 8.3 with OPcache, config, routes and views cached.
- The same 5,000-member database.
- ApacheBench (`ab -k`) with signed-in session cookies.
- Everything (MySQL, PHP and the load generator) on one Windows laptop.

| Scenario | Concurrency | Requests | Errors | Throughput | p50 | p95 |
|---|---:|---:|---:|---:|---:|---:|
| `/up` health check | 10 | 300 | 0 | 237 req/s | 30 ms | 93 ms |
| `/login` (guest) | 20 | 500 | 0 | 153 req/s | 114 ms | 248 ms |
| Member dashboard | 10 | 300 | 0 | 58 req/s | 156 ms | 263 ms |
| Discover (warm) | 10 | 200 | 0 | 35 req/s | 258 ms | 385 ms |
| Discover (warm) | 25 | 250 | 0 | 34 req/s | 705 ms | 1,250 ms |
| Requests | 10 | 300 | 0 | 83 req/s | 104 ms | 210 ms |
| Messages | 10 | 300 | 0 | 85 req/s | 104 ms | 193 ms |
| Admin dashboard | 5 | 100 | 0 | 25 req/s | 184 ms | 211 ms |

**Reading it**:
- Discovery is the heaviest page and tops out at about 35 searches per second on this laptop. Beyond that, extra concurrency only queues (compare c10 and c25).
- An active member opens discovery perhaps once a minute, so one comparable 2-vCPU server serves on the order of a thousand members browsing at the same moment.
- Nginx with PHP-FPM on Linux is normally faster than Windows Apache.
- Repeat the test on the staging server before launch (§6) and record the numbers here.

## 5. Scaling limits and when to act

| Limit | Current behaviour | Act when |
|---|---|---|
| Discovery candidate cap | The 600 most recently active eligible members are scored per search (`DiscoveryService::CANDIDATE_CAP`). The index scan stops at the cap, so this cost no longer grows with membership. | Members report not finding people: raise the cap or add finer filters. |
| Cold compatibility | About 400 ms for 600 new pairs, then cached per pair until either member's matching data or the rules change. A rule change makes every member's next search cold once. | Rule changes become frequent with more than about 20,000 members: precompute in a queued job after a rule change (designed, not built). |
| `compatibility_results` size | Up to 600 rows per active member. Rows not recomputed for 30 days are pruned (`zaryab:prune`). | Over about 10 million rows: shorten the retention setting. |
| Database cache, sessions and queue | MySQL tables (spec §2: database drivers first). | Lock waits in the slow log, or more than about 200 requests/s: move cache and sessions to Redis (`CACHE_STORE=redis`, `SESSION_DRIVER=redis`); no code changes. |
| Single server | Everything on one VPS. | CPU above 70% at peak: give MySQL its own server first, then add app servers behind a load balancer. Sessions and cache are already shared through the database, and the scheduler uses `onOneServer()`. |

Known small inefficiency: the member profile page repeats about 10 sub-millisecond lookups (45 queries in total, because nested components each resolve the profile). It is not worth a cache layer at current scale.

## 6. Guard rails

- **`tests/Feature/Performance/QueryBudgetTest`**: ten member and admin pages must run the same number of queries with 3 and with 15 extra members (no N+1), and fewer than 60 queries each. It also checks that discovery's batched search returns exactly what one query would, past excluded members and within the cap.
- **`Model::preventLazyLoading()`** outside production: any lazy-loaded relation fails tests and the smoke run.
- **`tests/Concurrency`**: real multi-process races on credits, wallet, introductions and payment callbacks (`docs/TESTING.md`).
- **Before each major release**: run `zaryab:benchmark` on the perf database and compare with §3.

## 7. Compatibility assessment system (added 2026-12-05)

Measured on a rebuilt `zaryab_perf`: 5,000 members, 40% of them answering the assessments, 239,000 answers in total. Reproduce with:

```bash
DB_DATABASE=zaryab_perf php artisan zaryab:perf-seed --members=5000 --introductions=4000 --audit=100000 --assessment=40
DB_DATABASE=zaryab_perf php artisan compatibility:build-vectors     # optional: warms every member's compiled vector
DB_DATABASE=zaryab_perf php artisan zaryab:benchmark --runs=3
```

| # | Finding | Fix |
|---|---|---|
| 9 | **Saving compiled vectors one row at a time**: building 600 stale vectors took 4.4 s and 1,207 queries. | One bulk upsert per 500 vectors, and a compact vector format in which questions hidden by conditions are listed once rather than stored per answer: 208 ms. |
| 10 | **The scorer walked every question even when neither member had answered it.** | A fast path skips questions with no answers on either side: cold discovery fell from 1,072 to 812 ms. |

| Page | Before the module | Now | Queries |
|---|---:|---:|---:|
| Discover, cold (600 new pairs, vectors already built) | 394 ms | 812 ms | — |
| Discover, warm | 131 ms | about 130 ms | — |
| Member profile page (with the detailed report) | 78 ms | 131 ms | 70 |

- **Why cold discovery doubled**: each of the 600 pairs is now scored over up to 280 questions in 18 domains, not 10 profile rules. The result is cached per pair in `compatibility_results`. A search is cold again only when either member changes an answer or an admin publishes a questionnaire or changes domain weights or thresholds, since that changes the ruleset hash.
- **After a deploy that changes the ruleset**, run `php artisan compatibility:build-vectors` so that members' first searches do not also pay for rebuilding vectors.
- **Profile page**: the stored calculation is reused while its inputs are unchanged, so only the first view of a pair after a change computes and stores it.
- **When to act**: if publishing questionnaires becomes frequent with more than about 20,000 members, or cold searches matter, precompute pair summaries for active members in a queued job after each publish. The scorer is pure, so this needs no change to the scoring code.
