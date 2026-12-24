# hammana: Questionnaire and multi-dimensional compatibility system

Status: **implemented** (approved 2026-12-05 with the default answers to every decision in §9). The design below is kept as written; where the build differs, the list right after this paragraph says so and wins. Architecture decisions 73–82 (`docs/ARCHITECTURE.md`) record the final choices.

**Where the implementation differs from this proposal**
- **Basic questionnaire**: 21 questions (10 kept from Phase 3 plus 11 new ones; one of them, `children.timing`, is shown only when relevant), not about 25. Religious practice is **not** in it: it is a high-sensitivity, consent-gated question, and the basic questionnaire is required before sending requests, so it must not contain anything a member has to consent to.
- **Vector rebuilds**: no queued job. A stale vector (its member changed an answer, or the ruleset hash changed) is rebuilt the next time it is read and bulk-upserted in chunks of 500. `php artisan compatibility:build-vectors` warms all of them after a deploy.
- **Vector format**: `{hidden, answers}`, where `answers` holds compact facets (`s` self, `p` preference, `e` expectation, `i` importance, `f` flexibility, `c` confidence, `u` undecided, `d` declined, `r` stale schema). Questions hidden by their conditions are listed in `hidden`, so a missing answer and a not-applicable question are told apart.
- **Explanations**: rule-based template sentences only. No AI provider is configured (§9.9); the `CompatibilityAdvisor` port remains for a later one.
- **Performance**: measured, not estimated (§7). On 5,000 members with 40% of them answering the assessments, a cold discovery search takes about 812 ms (394 ms before this module) and a warm one about 130 ms. See `docs/PERFORMANCE.md` §7.
- **Upgrade migration**: converting existing answers to encrypted facet payloads takes about 3 minutes per 35,000 answers. `docs/DEPLOYMENT.md` §8 explains how to run it.

## 1. How it fits what exists

hammana already has a small questionnaire module (Phase 3) and a rule-based matching engine. This design **extends** them rather than building a second system next to them.

| Existing (Phase 3–8) | What happens to it |
|---|---|
| `questionnaires`, `questionnaire_categories`, `questions`, `question_options`, `member_answers` | Kept. Questions become stable identities with immutable versions. Categories become subdomains. Answers gain facets, history and encryption. The 16 current questions and all existing answers are migrated as version 1 of the "basic" questionnaire. No answer is lost. |
| `matching_rules` + `CompatibilityEngine` (profile-level rules: age range, marital status, education, smoking, height) | Kept as the **eligibility layer** for discovery, unchanged. The spec's per-question rules get a different table name (`question_match_rules`) to avoid a clash. |
| `compatibility_results` (directional discovery cache) | Kept as the fast discovery cache. It gains the new overall band and the hard-incompatibility flag. Full reports live in the new `compatibility_calculations` tables. |
| `CompatibilityAdvisor` contract (rule-based explanations) | Becomes the explanation stage. An optional AI advisor can only rephrase the structured result (§5.8). |
| Introductions, membership, privacy, counseling consent, admin permissions, audit, anonymiser | Integrated: discovery excludes hard incompatibilities; the profile page shows the report; the counseling "questionnaire" share uses domain results; the anonymiser erases answers, history and calculations. |

## 2. Question taxonomy (18 domains, 280 questions)

Each domain has a weight (default 1.0) and a policy on whether it may hold hard constraints. "Hard constraints" means a member may mark a question in the domain as non-negotiable (a deal breaker). All of these values are editable by admins and versioned.

| # | Domain (key) | Subdomains | Questions | Hard constraints allowed? | Default sensitivity |
|---|---|---|---:|---|---|
| 1 | شخصیت و ویژگی‌های فردی (`personality`) | انرژی اجتماعی · نظم و برنامه‌ریزی · هیجان و آرامش · تصمیم‌گیری | 16 | No | low |
| 2 | ارزش‌ها، باورها و اصول زندگی (`values`) | باورها و آداب معنوی · صداقت و اخلاق · سنت و نوگرایی | 16 | Only self-declared practice questions | **high** (beliefs) |
| 3 | اهداف آینده و چشم‌انداز زندگی (`future`) | اولویت‌های پنج سال آینده · تحصیل و پیشرفت · سبک زندگی آینده | 14 | Yes | low |
| 4 | نگرش مالی و انتظارات اقتصادی (`finance`) | درآمد و خرج · پس‌انداز و بدهی · مدیریت مشترک پول · مهریه، جهیزیه و هزینه‌های ازدواج | 18 | Yes (not مهریه) | medium |
| 5 | فرزند و فرزندپروری (`children`) | تمایل و زمان · تعداد · سبک تربیت · تقسیم مسئولیت | 16 | Yes | medium |
| 6 | خانواده و مرزها (`family`) | ارتباط با خانواده اصلی · مرزها و دخالت · رفت‌وآمد · حمایت از والدین | 18 | Yes | medium |
| 7 | حل اختلاف و مسئله‌گشایی (`conflict`) | رفتار در بحث · آشتی و جبران · تصمیم در اختلاف | 16 | No | low |
| 8 | ارتباط عاطفی و ابراز محبت (`emotion`) | ابراز محبت · دریافت محبت · گفت‌وگو درباره احساسات | 16 | No | medium |
| 9 | سبک زندگی و عادت‌های روزانه (`lifestyle`) | خواب و برنامه روزانه · تغذیه · نظم خانه · فضای مجازی | 18 | Smoking only (existing profile rule) | low |
| 10 | شغل و فعالیت‌های اجتماعی (`career`) | اشتغال هر دو همسر · ساعات کار و سفر کاری · فعالیت اجتماعی | 14 | Yes | low |
| 11 | ترجیحات فرهنگی و اجتماعی (`culture`) | مراسم و آداب · پوشش و ظاهر · مهمانی و تفریح جمعی · زبان و فرهنگ محلی | 14 | Only مراسم; **never** ethnicity or language | **high** (پوشش، فرهنگ قومی) |
| 12 | محل زندگی، جابه‌جایی و مهاجرت (`residence`) | شهر و محله · جابه‌جایی · مهاجرت | 14 | Yes | low |
| 13 | حریم شخصی و استقلال (`privacy`) | تلفن و فضای مجازی · دوستان · وقت شخصی | 14 | No | medium |
| 14 | نقش‌ها و مسئولیت‌های مشترک (`roles`) | کارهای خانه · تصمیم‌های مهم · مسئولیت مالی | 16 | No | low |
| 15 | مدیریت استرس و شرایط دشوار (`stress`) | رفتار زیر فشار · حمایت از همسر · بحران و بیماری | 14 | No | medium |
| 16 | تعهد، اعتماد و انتظار از ازدواج (`commitment`) | معنای ازدواج · وفاداری و مرزها · اعتماد و شفافیت | 16 | Yes | medium |
| 17 | سلامت و مراقبت متقابل (`health`) | سبک زندگی سالم · سلامت روان (بدون تشخیص) · شرایط سلامت | 14 | **No** (never a hard constraint) | **high** |
| 18 | علایق و اوقات فراغت (`leisure`) | آخر هفته · سفر · ورزش و هنر · رسانه و سرگرمی | 16 | No | low |
| | **Total** | 61 subdomains | **280** | | |

Two flows:
- **Basic questionnaire**: about 25 essential questions, taking 8–10 minutes. It covers the current preference questions plus the main deal-breaker topics: children, relocation and migration, both spouses working, living near the families, smoking, and religious practice (optional).
  - It is part of profile readiness. It is needed to **send** introductions, not to browse.
- **Detailed compatibility assessment**: 18 domain modules of about 6–10 minutes each, roughly 2 hours in total, answered in any order, with optional questions skippable.
  - The dashboard invites members to complete it, domain by domain, after the basic flow.

## 3. Database schema

New tables are marked ⊕ and changed tables ✎. Every table has `id` and timestamps unless noted. "Immutable" means a model guard plus MySQL `BEFORE UPDATE` / `BEFORE DELETE` triggers, as the ledgers already use.

### 3.1 Question bank

```
⊕ questionnaire_domains
    key (unique), title, description, purpose_text (why we ask, shown to members),
    weight decimal(4,2) default 1.00, hard_constraints_allowed bool, default_sensitivity (low|medium|high),
    min_coverage_pct tinyint default 60, min_comparable tinyint default 3, sort_order, is_active

⊕ questionnaire_subdomains
    questionnaire_domain_id, key (unique per domain), title, description, sort_order, is_active

✎ questionnaires              (identity of a questionnaire; content lives in versions)
    + key (unique), + kind (basic|assessment), + questionnaire_domain_id nullable, + estimated_minutes
    (existing title, description, sort_order kept; is_active becomes "has a published version")

⊕ questionnaire_versions      (draft → published → archived; published rows immutable)
    questionnaire_id, version (unique per questionnaire), status, change_summary,
    content_hash char(64), created_by, published_by, published_at, archived_at

✎ questions                   (stable identity; never deleted)
    key (unique, existing), + questionnaire_domain_id, + questionnaire_subdomain_id,
    + current_version_id → question_versions
    (existing columns stay for backward compatibility and are filled from the current version)

⊕ question_versions           (immutable once used by a published questionnaire version)
    question_id, version, title, description, example_text, purpose_text,
    type, facets json, min, max, step, unit,
    is_required, sensitivity (low|medium|high), visibility (private|summary|shareable),
    affects_score bool, dealbreaker_allowed bool, default_importance tinyint(1–3),
    weight tinyint(1–5), matching_strategy (similarity|complementarity|constraint|none),
    complementary_question_key nullable, allow_explanation bool,
    answer_schema_hash char(64)   -- changes only when the meaning of the stored answers changes

✎ question_options            (+ question_version_id; value stays a stable key)
    question_version_id, value, label, description, ordinal smallint nullable (for distances), sort_order

⊕ questionnaire_version_items (the questions a questionnaire version contains, in order)
    questionnaire_version_id, question_version_id, questionnaire_subdomain_id, sort_order, required_override nullable

⊕ question_conditions         (show a question only when its conditions hold; all or any)
    questionnaire_version_id, question_version_id (target), group_no, logic (all|any),
    depends_on_question_key, facet (self|preference|expectation), operator (eq|in|not_in|gte|lte|answered|not_answered),
    value json

⊕ question_match_rules        (how two answers compare; one or more per question version)
    question_version_id, strategy, left_facet, right_facet,      -- e.g. expectation(A) vs self(B)
    method (matrix|ordinal_distance|jaccard|rank_distance|range_contains|sum_target),
    params json,           -- matrix cells, tolerance, target sum, etc.
    symmetric bool, combine (mean|min)
```

Versioning rules:
- **Drafts** are freely editable.
- **Publishing**: a questionnaire version freezes its items, conditions, question versions and match rules.
  - Editing a published question creates a new question version inside a new draft questionnaire version.
  - Publishing a new version archives the previous one.
  - Each calculation records the exact versions it used.
- **Effect on old answers**: an answer keeps the question version it was given under.
  - Same `answer_schema_hash` as the current version (for example, only the wording got clearer): the answer stays valid.
  - Different hash (for example, new options or a different scale): the answer stays in history, is shown to the member as "please confirm again", and is **not** used for scoring until confirmed.

### 3.2 Members' answers

```
⊕ questionnaire_assignments   (who is offered which questionnaire, and whether it is required)
    questionnaire_id, audience (all_members|after_basic|manual), user_id nullable (manual),
    is_required bool, available_from, available_until

⊕ member_questionnaire_progress
    user_id, questionnaire_version_id, status (not_started|in_progress|completed),
    visible_count, answered_count, required_answered, skipped_count, last_question_key,
    started_at, completed_at          unique(user_id, questionnaire_version_id)

✎ member_answers              (one current row per member and question)
    user_id, question_id, question_version_id,
    payload  text ENCRYPTED (Laravel encrypter):
        { self, preference, expectation, importance, flexibility, confidence,
          undecided, declined, explanation }
    revision int, answered_at, needs_reconfirmation bool
    -- all answers are encrypted at rest (decision 9.4); no answer value is queryable in SQL

⊕ member_answer_history       (append-only; immutable)
    member_answer_id, user_id, question_id, question_version_id, revision,
    payload text ENCRYPTED, answered_at, replaced_at, source (member|migration)

⊕ member_compatibility_vectors (compiled, normalized answers for fast scoring; one row per member)
    user_id (unique), ruleset_hash, payload text ENCRYPTED, answers_signature, compiled_at
    -- rebuilt in a queued job after answers change; scoring reads 1 row per member instead of ~280

⊕ member_sensitive_consents   (consent before answering a high-sensitivity domain)
    user_id, questionnaire_domain_id, consented_at, revoked_at
    -- revoking deletes that domain's answers and history, and invalidates calculations
```

### 3.3 Results

```
⊕ compatibility_calculations  (one row per pair per computation; old rows are kept as history)
    user_low_id, user_high_id, scoring_version ('2.0'), ruleset_hash, inputs_signature,
    status (complete|insufficient|hard_incompatible), overall_score nullable, overall_band,
    confidence (low|medium|high), coverage_pct, comparable_count, missing_count,
    computed_at, superseded_at nullable                index(user_low_id, user_high_id, superseded_at)

⊕ compatibility_domain_results
    compatibility_calculation_id, questionnaire_domain_id, status (valid|insufficient),
    score nullable, band, coverage_pct, comparable_count, missing_count,
    similar_count, complementary_count, discuss_count

⊕ compatibility_explanations  (structured items; text is rendered from templates at display time)
    compatibility_calculation_id, questionnaire_domain_id, question_id nullable,
    kind (similar|complementary|discuss|compromise|missing), severity tinyint, template_key

⊕ deal_breaker_results        (internal; never shown to the other member)
    compatibility_calculation_id, holder_user_id, question_id,
    outcome (satisfied|hard_incompatible|insufficient)
```

Storage budget:
- **Discovery**: needs only the overall band, status and hard flag per pair. These go into the existing `compatibility_results` cache, one row per pair.
- **Full reports**: the calculation with its domain results, explanations and deal-breaker rows is stored only when someone actually opens it, on a profile page or an accepted introduction. A cold discovery search therefore writes 600 summary rows, not about 25,000 detail rows.

## 4. Answer model

Each question version declares its facets. Members only see the fields that are switched on.

| Facet | Meaning | Example prompt (Persian UI) |
|---|---|---|
| `self` | My behavior or situation now | «خودتان معمولاً…» |
| `preference` | What I would like for our shared life | «ترجیح شما برای زندگی مشترک…» |
| `expectation` | What I expect from my future spouse (an accepted set or range) | «از همسر آینده‌تان چه انتظاری دارید؟ (هر گزینه‌ای که برایتان پذیرفتنی است)» |
| `importance` | 1 کم‌اهمیت · 2 مهم · 3 خیلی مهم · 4 غیرقابل‌مذاکره (4 only where `dealbreaker_allowed`) | «این موضوع چقدر برایتان مهم است؟» |
| `flexibility` | 0 انعطاف ندارم · 1 تا حدی · 2 زیاد | «اگر همسرتان نظر دیگری داشت، چقدر حاضرید کنار بیایید؟» |
| `confidence` | 1 مطمئن نیستم · 2 تا حدی · 3 مطمئنم | «چقدر از این پاسخ مطمئنید؟» |
| `undecided` | "I have not decided yet": a valid answer, never scored, listed as a topic to discuss | «هنوز تصمیم نگرفته‌ام» |
| `declined` | "Prefer not to answer" (sensitive questions): never scored, never penalized | «ترجیح می‌دهم پاسخ ندهم» |
| `explanation` | Optional short note, encrypted. Never scored, never shown to other members. | «اگر توضیحی دارید (اختیاری)» |

How answers are saved:
- Answers save automatically on every change (Livewire, debounced).
- Each save that changes the payload increments `revision` and copies the previous payload to `member_answer_history`, in the same transaction.
- After a save, the member's compiled vector is rebuilt by a queued job, and their cached pair results are marked stale (the existing signature mechanism).

## 5. Scoring model (algorithm version 2.0)

The scorer is a pure service, `CompatibilityScorer::score(Vector $a, Vector $b, Ruleset $r): Result`. It does no database or UI work, so the same inputs always give the same output.

### 5.1 Comparable answers
Question *q* is **comparable** for a pair when all of these hold:
- it `affects_score`;
- both members have a valid answer for the facets its rule uses;
- neither answer is `undecided`, `declined` or `needs_reconfirmation`;
- the question was visible to both (its conditions held for both).

Everything else counts as **missing** for that domain. Missing never counts as a match.

### 5.2 Per-question score s ∈ [0, 1]
| Strategy | Methods | Rule |
|---|---|---|
| **Similarity** | `matrix` (categorical, with partial credit, e.g. 0.6 for neighbouring views), `ordinal_distance` (s = 1 − d/range, with full credit within a tolerance), `jaccard` (sets), `rank_distance` (1 − normalized Spearman footrule) | Symmetric; s is the same both ways. |
| **Complementarity** | `matrix` (explicit cell values, may be asymmetric, e.g. «برنامه‌ریز» × «همراه برنامه» = 1.0), cross-facet `jaccard` (A's way of *receiving* affection vs B's way of *giving* it), `sum_target` (s = 1 − \|a + b − T\| / T, e.g. shares of housework summing to 100%) | Defined explicitly per question. Different answers are **not** assumed compatible or incompatible. |
| **Constraint** | `range_contains` / set membership: A's `expectation` vs B's `self` | 1 if satisfied, else 0. Evaluated in both directions; the question score is the **minimum**. |

Flexibility softens differences: a direction scoring below 1 is lifted to s + (1 − s) × f, where f = 0, 0.15 or 0.30 for the expectation holder's flexibility 0, 1 or 2. Confidence never changes a score; it only feeds the confidence indicator, so it cannot be used to game results.

### 5.3 Weights
- Question weight: *w*<sub>q</sub> = question weight (1–5) × importance factor.
- Importance factor = m(max(I<sub>A</sub>, I<sub>B</sub>)), with m(1) = 0.75, m(2) = 1, m(3) = 1.5 and m(4) = 2. A topic counts as much as it matters to whichever member cares more. A missing importance uses the question's default.
- Domain score: **D**<sub>d</sub> = Σ *w*<sub>q</sub>·s<sub>q</sub> / Σ *w*<sub>q</sub>, over comparable questions only. This is a weighted mean, so a domain with 18 questions has no more pull than one with 14.
- Coverage<sub>d</sub> = Σ *w*<sub>q</sub>(comparable) / Σ *w*<sub>q</sub>(all scoring questions visible to both).
- A domain is **valid** when coverage ≥ `min_coverage_pct` (default 60%) **and** comparable ≥ `min_comparable` (default 3). Otherwise it is marked "insufficient information", with no number.

### 5.4 Overall score
- **Overall** = Σ W<sub>d</sub>·D<sub>d</sub> / Σ W<sub>d</sub>, over **valid** domains only, using the domain weights W<sub>d</sub>.
- The status is **complete** only when the valid domains carry at least 50% of the total domain weight and number at least 6 (both thresholds are settings). Otherwise the status is **insufficient**: no overall number is produced, but the valid domains and explanations are still shown.
- **Confidence**: overall coverage × mean answer confidence, shown as کم / متوسط / زیاد.
- **Missing-answer count**: reported per domain and overall.

### 5.5 Deal breakers
- **When a question is a deal breaker**: the domain allows hard constraints, the question has `dealbreaker_allowed`, its rule is a constraint, and the member marked importance 4 (غیرقابل‌مذاکره). Before saving, the member sees what this means: «با این انتخاب، کسانی که پاسخشان … است به شما پیشنهاد نمی‌شوند و شما هم به آن‌ها پیشنهاد نمی‌شوید.»
- **The member's own list**: their deal breakers are listed on their questionnaire page, where they can review and remove them.
- **Evaluation**: the holder's expectation is checked against the other member's **self** answer.
  - Missing, undecided or declined answers give **insufficient**: never a rejection, but a "topic to discuss".
  - A clear mismatch gives **hard_incompatible**.
- **Effect**: a hard incompatibility removes the pair from each other's discovery results in both directions, and blocks new introduction requests between them.
  - The other member is never told which answer caused it. They are simply not shown each other.
  - An introduction that already exists is not affected (the existing request rules apply).
- **Admin control**: admins choose which domains and questions may be deal breakers (§2 policy). Health, ethnicity, language and appearance can never be deal breakers.

### 5.6 Classification of each comparable question
| Class | Rule |
|---|---|
| Hard incompatibility | deal-breaker failure (§5.5) |
| Significant difference | s < 0.35 and importance ≥ 3 for either member |
| Negotiable difference | s < 0.65, and not significant |
| Complementary preference | complementarity strategy, different answers, s ≥ 0.65 |
| Similar | s ≥ 0.80 |
| Insufficient information | not comparable (§5.1) on a question either member marked important |

### 5.7 Reproducibility and history
- **Recorded inputs**: each calculation stores `scoring_version` (code), `ruleset_hash` (the published questionnaire versions, rules, weights and thresholds) and `inputs_signature` (both members' answer revisions).
- **Reproducing**: recomputing with the same inputs gives a byte-identical result, which is covered by a test.
- **History**: a change creates a new calculation row and supersedes the previous one, which is kept with the versions it was computed under.

### 5.8 Explanations and AI
- **Templates**: explanations are template sentences per question and class, written so they never reveal a raw answer. Examples:
  - «در موضوع **مدیریت درآمد خانواده** دیدگاه‌های نزدیکی دارید.»
  - «در **زمان فرزنددار شدن** نگاهتان متفاوت است؛ این موضوعی است که بهتر است پیش از تصمیم، درباره‌اش گفت‌وگو کنید.»
  - «در **سبک برنامه‌ریزی** روش‌هایتان مکمل یکدیگرند.»
  - «برای **مرزهای خانوادگی** هنوز اطلاعات کافی نداریم.»
- **Disclaimer**: every report shows that it is a guide to conversation, not a scientific prediction or guarantee.
- **AI** (optional, off by default): it may only rephrase the structured result (domain bands and explanation keys). It never receives answers, photos, names or free text. It cannot change scores, invent missing answers, or infer beliefs, health or personality.

## 6. Privacy rules

- **Encryption**: all answers and their history are encrypted at rest (`APP_KEY`). Compiled vectors are encrypted as well.
- **Consent**: high-sensitivity domains (values and beliefs, culture and appearance, health) need a one-time consent per domain before the questions appear. The consent screen explains why the domain is asked about. Revoking consent deletes that domain's answers.
- **Visibility per question**:
  - `private`: used only for scoring, never shown.
  - `summary`: may appear only as a theme in explanations.
  - `shareable`: the **owner** may choose to show their actual answer to someone they have an **accepted** introduction with. It is off by default and set per question.
- **No staff access**: staff have no screen that shows an individual member's answers. Admin reports are aggregates only, and a figure is shown only when it covers at least 10 members. Any future access for support would need its own permission and would be audited.
- **Never exposed**: answers do not appear in URLs, logs, search, public profiles or analytics. The audit log records "answers updated (domain, count)", never values.
- **Retention and deletion**: answers and history are kept while the account exists. The account anonymiser deletes answers, history, vectors, consents and the member's calculations.

## 7. Performance plan

- **Scoring cost**: a pair compares about 150 comparable questions in roughly 0.2 ms, using compiled vectors. A cold discovery search over 600 candidates adds an estimated 150–250 ms, which will be measured with `zaryab:benchmark` in implementation phase 5, against today's 394 ms cold search.
- **Fallback**: if the measured cost is too high, scoring moves to a queued precompute after each answer change, which the existing cache signature already supports.
- **Per-pair results** are cached until either member's answers or the ruleset change.

## 8. Sample questions (24, all 18 domains)

Notation:
- **Facets**: S = self, P = preference, E = expectation, I = importance, F = flexibility, C = confidence, U = undecided allowed, X = optional explanation.
- **Rule**: the comparison for A×B. Matrix cells not listed score 0.
- Every listed option value is a stable key.

**1. `personality.recharge`**: شخصیت › انرژی اجتماعی · rating scale 1–5 · weight 2 · sensitivity low · visibility summary
- **پرسش:** «بعد از یک هفتهٔ پرکار، معمولاً با چه کاری دوباره سرحال می‌شوید؟»
- **راهنما:** «پاسخ درست یا غلط ندارد؛ هر دو سرِ طیف برای زندگی مشترک قابل‌احترام است.»
- **Scale:** ۱ «ماندن در خانه و تنهایی» … ۵ «دورهمی و جمع شلوغ دوستان».
- **Facets:** S, I, F.
- **Rule:** similarity, ordinal distance, full credit within 1 step, range 4.
- **Purpose:** how much time with people and time alone each member needs.

**2. `personality.planning_style`**: شخصیت › نظم و برنامه‌ریزی · scenario choice · weight 3 · low · summary
- **پرسش:** «برای یک سفر سه‌روزه، کدام توصیف به شما نزدیک‌تر است؟»
- **Options:**
  - `detailed` «برنامهٔ روزبه‌روز را از قبل دقیق می‌نویسم»
  - `outline` «چند کار اصلی را مشخص می‌کنم و بقیه را همان‌جا تصمیم می‌گیرم»
  - `spontaneous` «ترجیح می‌دهم بی‌برنامه بروم و ببینم چه پیش می‌آید»
  - `follower` «اگر همراهم برنامه بریزد، با کمال میل همراهی می‌کنم»
- **Facets:** S, F.
- **Rule:** complementarity matrix:
  - detailed×follower 1.0; detailed×detailed 0.9; detailed×outline 0.8; detailed×spontaneous 0.2;
  - outline×(any) 0.8;
  - spontaneous×spontaneous 0.8; spontaneous×follower 0.7;
  - follower×follower 0.5.
- **Purpose:** whether the two planning styles fit together, not whether they are identical.

**3. `values.honest_feedback`**: ارزش‌ها › صداقت و اخلاق · scenario · weight 2 · low · summary
- **پرسش:** «همسرتان برای شما هدیه‌ای گران خریده که به سلیقه‌تان نیست و نظرتان را می‌پرسد. چه می‌کنید؟»
- **Options:**
  - `kind_truth` «با مهربانی نظر واقعی‌ام را می‌گویم»
  - `soft_later` «از جنبه‌های خوبش می‌گویم و بعداً سلیقه‌ام را غیرمستقیم مطرح می‌کنم»
  - `white_lie` «می‌گویم خیلی دوستش دارم تا دلش نشکند»
- **Facets:** S, E.
- **Rule:** similarity matrix: kind_truth×soft_later 0.7; soft_later×white_lie 0.6; kind_truth×white_lie 0.3.
- **Complementary question:** `values.honesty_expectation` (how they want to be told the truth).

**4. `values.religious_practice`**: ارزش‌ها › باورها و آداب معنوی · single choice · weight 4 · **high** (consent) · private
- **پرسش:** «انجام فرایض و آداب دینی در زندگی روزمرهٔ شما چه جایگاهی دارد؟»
- **Options (ordinal):**
  - `central` «محور زندگی من است»
  - `important` «مهم است و تا حد زیادی انجام می‌دهم»
  - `personal` «امری شخصی است و گاهی انجام می‌دهم»
  - `not_part` «بخشی از برنامهٔ روزمره‌ام نیست»
  - plus «ترجیح می‌دهم پاسخ ندهم» (declined)
- **E prompt:** «کدام حالت‌ها برای همسر آینده‌تان پذیرفتنی است؟» (multi).
- **Facets:** S, E, I (deal breaker allowed, practice only), F.
- **Rule:** constraint, E(A) contains S(B), both directions, min.
- **Purpose text:** «هم‌سویی در سبک زندگی دینی از مهم‌ترین موضوعات گفت‌وگو پیش از ازدواج است. پاسخ شما هرگز به کسی نشان داده نمی‌شود.»

**5. `future.priorities_5y`**: آینده › اولویت‌های پنج سال آینده · ranking · weight 3 · low · summary
- **پرسش:** «این موارد را به ترتیب اهمیت برای پنج سال آینده‌تان مرتب کنید.»
- **Items:** `career` پیشرفت شغلی · `education` ادامهٔ تحصیل · `children` فرزندآوری · `home` تهیهٔ خانه · `travel` سفر و تجربه · `savings` پس‌انداز و امنیت مالی · `family_time` وقت گذاشتن برای خانواده.
- **Facets:** P.
- **Rule:** similarity, rank distance on the top 5.

**6. `finance.income_management`**: مالی › مدیریت مشترک پول · single choice · weight 4 · medium · summary
- **پرسش:** «بعد از ازدواج، درآمد خانواده چطور مدیریت شود؟»
- **Options:**
  - `all_joint` «همهٔ درآمدها در یک حساب مشترک»
  - `joint_plus_own` «حساب مشترک برای هزینه‌ها و برای هر نفر سهمی شخصی»
  - `separate_split` «هر کس درآمد خودش را دارد و هزینه‌ها را تقسیم می‌کنیم»
  - `one_manages` «مدیریت کل با یکی از ما باشد»
- **Facets:** P, I, F, U.
- **Rule:** similarity matrix: all_joint×joint_plus_own 0.7; joint_plus_own×separate_split 0.6; one_manages×all_joint 0.5; all_joint×separate_split 0.2.

**7. `finance.surplus`**: مالی › پس‌انداز و خرج · rating 1–5 · weight 3 · low · summary
- **پرسش:** «اگر هر ماه مبلغی اضافه بماند، تمایل شما به کدام سمت است؟»
- **Scale:** ۱ «تقریباً همه را پس‌انداز کنم» … ۵ «بیشترش را برای تجربه‌ها و لذت‌های امروز خرج کنم».
- **Facets:** S, P, I.
- **Rule:** similarity, ordinal distance on P, tolerance 1.
- **Complementary question:** `finance.debt_comfort` («وام و خرید قسطی برای شما چقدر پذیرفتنی است؟»).

**8. `finance.mahr`**: مالی › مهریه و هزینه‌های ازدواج · single choice · weight 3 · medium · summary
- **پرسش:** «نگاه شما به تعیین مهریه چیست؟»
- **Options:**
  - `symbolic` «نمادین و ساده»
  - `customary` «متعارف و متناسب با عرف دو خانواده»
  - `security` «مبلغ قابل‌توجه به‌عنوان پشتوانهٔ مالی»
  - `together` «با گفت‌وگوی دو خانواده تصمیم بگیریم»
- **Facets:** P, I, F.
- **Rule:** similarity matrix: `together`×any 0.8; symbolic×customary 0.6; customary×security 0.6; symbolic×security 0.2.
- **Deal breaker:** **not allowed**; this is a topic for negotiation.
- **Purpose:** «اختلاف در این موضوع رایج است؛ دانستن آن از ابتدا گفت‌وگو را ساده‌تر می‌کند.»

**9. `children.want`**: فرزند › تمایل و زمان · single choice · weight 5 · medium · summary
- **پرسش:** «آیا دوست دارید در آینده فرزند داشته باشید؟»
- **Options:** `yes` «بله» · `probably` «احتمالاً بله» · `probably_not` «احتمالاً نه» · `no` «نه»; U allowed.
- **Facets:** S, E, I (deal breaker allowed), F.
- **Rule:** constraint, E(A) contains S(B).
- **Conditional follow-up:** `children.timing`.
- **Migration:** replaces the existing `wants_children`; old answers are mapped as yes→yes, maybe→undecided, no→no.

**10. `children.timing`**: فرزند › تمایل و زمان · single choice · **conditional**: shown when `children.want.self ∈ {yes, probably}` · weight 3 · low
- **پرسش:** «دوست دارید چه مدت بعد از ازدواج فرزنددار شوید؟»
- **Options (ordinal):** `within_2` «در دو سال اول» · `2_to_4` «دو تا چهار سال بعد» · `after_5` «پنج سال بعد یا دیرتر» · `flexible` «بسته به شرایط، با هم تصمیم می‌گیریم».
- **Facets:** P, I, F.
- **Rule:** similarity, ordinal distance; `flexible`×any = 0.8.
- **Missing case:** when only one member is shown the question, it is not comparable, and `children.want` already decides the difference.

**11. `family.live_near_parents`**: خانواده › مرزها · single choice · weight 4 · medium · summary · X
- **پرسش:** «زندگی مشترک در خانه یا ساختمان خانوادهٔ یکی از طرفین را چطور می‌بینید؟»
- **Options:** `prefer` «ترجیح می‌دهم» · `short_term` «برای مدتی کوتاه قابل‌قبول است» · `if_needed` «فقط در صورت ضرورت، مثلاً مراقبت از والدین» · `no` «قابل‌قبول نیست».
- **Facets:** P, E, I (deal breaker allowed), F, X.
- **Rule:** constraint, E(A) contains P(B), plus similarity on P (weight split 50/50).

**12. `family.visit_frequency`**: خانواده › رفت‌وآمد · single choice · weight 2 · low · summary
- **پرسش:** «در حالت عادی دوست دارید چند وقت یک‌بار با خانوادهٔ خودتان رفت‌وآمد داشته باشید؟»
- **Options (ordinal):** `few_weekly` «چند بار در هفته» · `weekly` «هفته‌ای یک بار» · `biweekly` «دو هفته یک بار» · `monthly` «ماهی یک بار» · `rarely` «کمتر».
- **Facets:** P, I.
- **Rule:** similarity, ordinal distance, tolerance 1.
- **Complementary question:** `family.spouse_family_visits` (expectations about the other family).

**13. `conflict.after_argument`**: اختلاف › رفتار در بحث · scenario · weight 4 · low · summary
- **پرسش:** «بعد از یک بحث جدی با همسرتان، معمولاً به چه نیاز دارید؟»
- **Options:** `talk_now` «همان لحظه صحبت کنیم و حلش کنیم» · `cool_down` «چند ساعت برای آرام شدن وقت داشته باشم، بعد صحبت کنیم» · `next_day` «روز بعد با ذهن آرام گفت‌وگو کنیم» · `let_go` «ترجیح می‌دهم موضوع خودبه‌خود فراموش شود».
- **Facets:** S, F.
- **Rule:** complementarity matrix: talk_now×cool_down 0.6; cool_down×next_day 0.9; talk_now×next_day 0.5; let_go×talk_now 0.2; let_go×let_go 0.4. Same-answer cells are 1.0 except let_go×let_go.
- **Purpose:** «شیوهٔ آشتی کردن، از عوامل مهم رضایت در زندگی مشترک است.»

**14. `emotion.give_affection`** and **15. `emotion.receive_affection`**: عاطفه › ابراز و دریافت محبت · multiple choice (up to 3) · weight 3 each · medium · summary
- **Q14:** «محبت‌تان را بیشتر با کدام روش‌ها نشان می‌دهید؟»
- **Q15 (complementary to Q14):** «دوست دارید محبت را بیشتر چطور دریافت کنید؟»
- **Options for both:** `words` «کلمات و ابراز محبت کلامی» · `time` «وقت گذاشتن و همراهی» · `gifts` «هدیه و غافلگیری» · `help` «کمک عملی در کارها» · `touch` «محبت فیزیکی مثل در آغوش گرفتن» · `attention` «توجه به جزئیات و پیگیری حال».
- **Rule:** complementarity, cross-facet Jaccard: receive(A) vs give(B), and receive(B) vs give(A); mean.

**16. `lifestyle.sleep`**: سبک زندگی › خواب و برنامهٔ روزانه · single choice · weight 1 · low · summary
- **پرسش:** «در روزهای عادی معمولاً چه ساعتی می‌خوابید؟»
- **Options (ordinal):** `before_22` «قبل از ۲۲» · `22_24` «۲۲ تا ۲۴» · `24_02` «۲۴ تا ۲» · `after_02` «بعد از ۲» · `irregular` «نامنظم (مثلاً به‌خاطر شیفت کاری)».
- **Facets:** S, I.
- **Rule:** similarity, ordinal distance, tolerance 1; `irregular`×any 0.5.

**17. `career.spouse_work`**: شغل › اشتغال هر دو همسر · single choice · weight 4 · low · summary
- **پرسش (S):** «خودتان بعد از ازدواج چه برنامه‌ای برای کار کردن دارید؟» Options: `full_time` «تمام‌وقت» · `part_time` «پاره‌وقت» · `depends` «بسته به شرایط» · `not_working` «قصد کار کردن ندارم».
- **پرسش (E):** «شاغل بودن همسرتان را در چه حالت‌هایی پذیرفتنی می‌دانید؟» (multi).
- **Facets:** S, E, I (deal breaker allowed), F.
- **Rule:** constraint, E(A) contains S(B).
- **Migration:** replaces the existing `work_after_marriage`. The wording is gender-neutral on purpose.

**18. `residence.migration`**: محل زندگی › مهاجرت · single choice · weight 5 · low · summary
- **پرسش:** «آیا برنامه یا تمایلی برای مهاجرت به خارج از کشور دارید؟»
- **Options (ordinal):** `planned` «برنامهٔ مشخص دارم» · `open` «اگر فرصت مناسبی باشد، بله» · `unlikely` «بعید است» · `never` «به هیچ وجه».
- **Facets:** S, E, I (deal breaker allowed), F, U.
- **Rule:** constraint, E(A) contains S(B).
- **Complementary question:** `residence.relocate_city` (moving to another city in Iran). Replaces the existing `relocation`.

**19. `privacy.phone_access`**: حریم شخصی › تلفن و فضای مجازی · single choice · weight 3 · medium · summary
- **پرسش:** «دسترسی همسران به تلفن همراه یکدیگر را چطور می‌بینید؟»
- **Options:** `open` «کاملاً باز؛ چیزی برای پنهان کردن نیست» · `on_request` «در صورت نیاز و با اجازه» · `private` «حریم شخصی هر نفر محترم است».
- **Facets:** P, I, F.
- **Rule:** similarity matrix: open×on_request 0.6; on_request×private 0.6; open×private 0.15.

**20. `roles.housework_share`**: نقش‌ها › کارهای خانه · numeric slider 0–100 (step 10) · weight 3 · low · summary
- **پرسش:** «فکر می‌کنید چند درصد از کارهای خانه (آشپزی، نظافت، خرید روزانه) بر عهدهٔ شما باشد؟»
- **Facets:** P, F.
- **Rule:** complementarity, `sum_target` T = 100: s = 1 − |a + b − 100| / 100. For example, 60 + 40 gives s = 1, and 70 + 70 gives s = 0.6.
- **Purpose:** whether the two members' expectations add up, rather than whether they are the same.

**21. `commitment.opposite_sex_contact`**: تعهد › وفاداری و مرزها · single choice · weight 4 · medium · summary
- **پرسش:** «ارتباط همسرتان با افراد غیرهم‌جنس (همکار، هم‌کلاسی، دوست) را تا چه حد پذیرفتنی می‌دانید؟»
- **Options (ordinal):** `work_only` «فقط در حد کار و ضرورت» · `group_social` «در جمع‌های خانوادگی و دوستانه هم مشکلی نیست» · `personal` «دوستی شخصی هم با اعتماد قابل‌قبول است».
- **Facets:** P, E, I (deal breaker allowed), F.
- **Rule:** similarity, ordinal distance on P, plus constraint E(A) contains P(B).

**22. `stress.need_under_pressure`** with **`stress.support_style`**: استرس › رفتار زیر فشار / حمایت از همسر · single choice each · weight 3 · medium · summary
- **Q22a:** «وقتی تحت فشار کاری یا مالی هستید، بیشتر به چه چیزی از همسرتان نیاز دارید؟» Options: `space` «کمی فضا و تنهایی» · `practical` «کمک عملی برای حل مشکل» · `listen` «اینکه فقط گوش بدهد» · `distract` «حواسم را پرت کند و با هم بیرون برویم».
- **Q22b (complementary):** «وقتی همسرتان تحت فشار است، شما معمولاً چه می‌کنید؟» Same options.
- **Rule:** complementarity, cross-facet matrix: need(A) vs support(B) and need(B) vs support(A); the diagonal is 1.0 and listen×practical is 0.5.

**23. `culture.wedding_ceremony`**: فرهنگ › مراسم و آداب · single choice · weight 2 · low · summary
- **پرسش:** «مراسم عروسی را چطور تصور می‌کنید؟»
- **Options (ordinal):** `none` «بدون مراسم، فقط عقد ساده» · `small` «جمع کوچک خانوادگی» · `medium` «مراسم متوسط با دوستان و فامیل» · `large` «مراسم بزرگ و کامل»; plus `together` «هر طور دو خانواده توافق کنند».
- **Facets:** P, I, F.
- **Rule:** similarity, ordinal distance, tolerance 1; `together`×any 0.8.

**24. `health.disclosure_intent`**: سلامت › شرایط سلامت · single choice · **affects_score = no** · **high** (consent) · private
- **پرسش:** «اگر بیماری یا شرایط سلامتی دارید که فکر می‌کنید همسر آینده بهتر است پیش از ازدواج بداند، ترجیح می‌دهید چه زمانی مطرح شود؟»
- **Options:** `none` «چنین موردی ندارم» · `early` «در همان گفت‌وگوهای اول» · `after_trust` «بعد از شکل گرفتن اعتماد و پیش از تصمیم نهایی» · plus declined.
- **Rule:** none. It is never scored, never a constraint and never shown.
- **Purpose:** it only adds a neutral reminder to accepted introductions: «گفت‌وگو درباره سلامت جسمی و روانی پیش از تصمیم نهایی توصیه می‌شود.» It shows how the system handles health without inferring or exposing anything.

The full bank follows the same specification: each question has a purpose text, a strategy and a rule, and complementary or conditional links where needed. The ~25 basic questions are drawn from these domains, marked `kind = basic`.

## 9. Decisions needed before implementation

1. **Members see bands, not percentages**: زیاد, خوب, متوسط, کم, overall and per domain, plus explanations. This matches the current rule that no numeric score is shown. Staff see numbers only in aggregate reports.
2. **Which questions can be deal breakers**: the domain policy in §2 (yes for children, migration and relocation, both spouses working, living near the families, religious *practice*, opposite-sex contact; never health, ethnicity, language or appearance). Do you want to change this list?
3. **Effect of a hard incompatibility**: both members are hidden from each other in discovery and cannot send each other new requests.
4. **Encryption**: encrypt **all** answers, not only sensitive ones. This is safer and costs nothing at query time thanks to compiled vectors.
5. **Answer sharing**: a member may share the actual answer to a `shareable` question, per question, only with someone they have an accepted introduction with. Off by default.
6. **Basic questionnaire**: about 25 questions, required to send introduction requests but not to browse. The detailed assessment stays optional, with a quality badge «ارزیابی کامل‌تر» on cards when enough domains are complete.
7. **Default thresholds**:
   - a domain is valid at 60% coverage with at least 3 comparable questions;
   - the overall score needs at least 6 valid domains holding at least 50% of the total domain weight;
   - all of these are admin settings.
8. **Existing questions**: the current `wants_children`, `work_after_marriage` and `relocation` are replaced by richer versions (samples 9, 17, 18), with answers migrated as described. The preference questions (`pref_*`) stay for the discovery filters.
9. **AI explanations**: built as an optional, switched-off adapter with no provider chosen. Do you have a provider in mind, or should it stay rule-based only for now?

## 10. Implementation phases (after approval)

| Phase | Scope | Main tests |
|---|---|---|
| A | Schema and migrations, models, versioning guards and triggers, migration of existing questions and answers | versioning immutability, migration preserves answers |
| B | Admin: domains, subdomains, questionnaire versions (draft, published, archived), question editor with facets, options, conditions and match rules, member-view preview, publish workflow | publish freezes, conditions validate, permissions |
| C | Full 280-question Persian bank as reviewed seed files (one per domain), plus development-only sample members and answers | bank integrity: every question has a strategy, rule, purpose and valid options |
| D | Member experience: domain list with time estimates and progress, autosave, pause and resume, conditional display, sensitive-domain consent, deal-breaker confirmation, mobile layout | conditional display, incomplete questionnaires, answer history, consent |
| E | Scorer 2.0 (pure service), compiled vectors, deal breakers, discovery integration, benchmark | similarity, complementarity, constraint, deal breakers, missing answers, insufficient data, normalization, reproducibility |
| F | Explanations and report (profile page, accepted introductions, member dashboard), privacy-preserving templates, optional AI adapter | explanations never contain raw answers; historical results |
| G | Admin reports (completion per domain, distributions with k ≥ 10, deal-breaker usage), scoring settings (domain weights, thresholds) | aggregates respect k-anonymity, settings versioned |
| H | Privacy review, anonymiser extension, docs, full test run, smoke steps | privacy and authorization, deletion |

The question bank (phase C) is the largest single piece of work. Once the samples above are approved, I will write it domain by domain, in the same style and with the same level of specification.
