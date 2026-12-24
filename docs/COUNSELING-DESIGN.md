# Counseling centers: registration, approval, schedules and booking

Design for the counseling-centers extension (2026-12-07). It extends the existing
`Counseling` module; nothing is duplicated. Decisions marked **(D#)** are defaults that can be
changed; they are also recorded in `ARCHITECTURE.md` (decision 89 onward).

## 1. What existed (Phase 1 analysis)

| Existing | Purpose | Kept / changed |
|---|---|---|
| `counseling_centers` (name, city, address, phone, license_no, description, `is_active`) | Centers created by admins only | **Extended** with application data and an approval `status`. `is_active` is replaced by `status` (active → `approved`, inactive → `suspended`). |
| `counselors` (user_id required, center, `is_manager`, title, specialty, qualifications, license_no, bio, `is_active`) | Counselor **and** center-manager accounts | **Extended** with professional fields, approval `status`, own name/mobile; `user_id` becomes optional (a counselor needs no login to be bookable). Managers move to `counseling_center_users`; `is_manager` is dropped. `is_active` stays: the center's own on/off switch. |
| `counseling_cases`, `counseling_consents`, `counseling_notes` | Referral → member consent → counselor access to shared profile data, private encrypted notes | **Kept.** A case is now "information shared with a center (with consent) + notes". Its `appointment_at/appointment_mode` move to the new appointments table (data migrated). |
| Roles `counselor`, `center_manager`; permission `counseling.manage` | | Kept. New permissions `counseling.review` (approve/reject/suspend) and `counseling.view` (read-only, bookings). |
| Private photo disk + `PhotoController` pattern | | Reused for a new private `counseling` disk and an authorized document endpoint. |
| Settings, SMS templates (`TemplateService`), `MemberNotice`, `AuditLogger`, `x-ui.*` | | Reused for every new rule, message and screen. |

## 2. Schema changes (one migration, data-preserving)

```
counseling_centers   + status, source(self|admin), center_type, specialties(json), license_issuer,
                       license_expires_on, email, postal_code, website, logo_path,
                       representative_name, representative_position, representative_mobile,
                       submitted_at, approved_at, approved_by, review_message, created_by
                     - is_active   (migrated into status)
counseling_center_users   center_id, user_id (unique: one center per account), role(owner|manager|staff)
counselors           + first_name, last_name, mobile, status, degree, field_of_study, expertise(json),
                       license_issuer, license_expires_on, experience_years, languages(json),
                       photo_path, submitted_at, approved_at, approved_by, review_message
                     ~ user_id nullable      - is_manager (migrated into counseling_center_users)
counseling_document_types  applies_to(center|counselor), title, description, is_required, is_active, sort
counseling_documents       center_id, counselor_id?, document_type_id, disk, path, original_name, mime,
                           size, status(pending|accepted|rejected), review_note, uploaded_by, reviewed_by
counseling_status_events   subject(center|counselor|appointment) + id, center_id, from, to, actor_id,
                           message (shown to the center/member), internal_note (admins only)  — append-only
counselor_methods          counselor_id, method(in_person|online), is_enabled, session_minutes,
                           buffer_minutes, location_mode(center|custom), location_address,
                           online_provider, meeting_link (encrypted), fee_rial (informational)
counselor_availabilities   counselor_id, weekday(0=Sat…6=Fri), starts_at, ends_at, methods(json),
                           effective_from?, effective_until?   (recurring weekly intervals)
counselor_schedule_exceptions  center_id, counselor_id? (null = whole center), starts_at, ends_at,
                           kind(closed|extra), methods(json, for extra), reason
counseling_appointments    member_id, center_id, counselor_id, counseling_case_id?, method, starts_at,
                           ends_at, status, topic, member_note, location_text, meeting_link (encrypted),
                           active_slot (unique; "counselor@start" while pending/confirmed, else null),
                           decided_by, decided_at, cancelled_by, cancel_reason
```

Existing data: active centers become `approved`, inactive `suspended`; all counselors become
`approved` with their names copied from the user account; every `is_manager` counselor becomes a
`manager` in `counseling_center_users` (its counselor row is removed only when no case refers to
it); every case with an `appointment_at` becomes a confirmed appointment.

## 3. Workflows

```
Center application / counselor application (same lifecycle, independent of each other)

  draft ──submit──▶ submitted ──admin opens──▶ under_review ──approve──▶ approved ◀──reactivate──┐
    ▲                  │                          │   │                    │                    │
    │                  └──────────────┬───────────┘   └──reject──▶ rejected (final; may start   │
    │                                 ▼                              a new draft by editing)    │
    └──center edits── needs_info ◀─request info                   approved ──suspend──▶ suspended
                     (resubmit → submitted)
```

* A self-registered center starts as `draft` (D1). Admin-created centers start as `draft` too and
  the admin may approve them directly once verified (`source = admin`). The approver and time are
  recorded on the row and in `counseling_status_events`.
* Approval requires every **required, active** document type to have an accepted or pending upload
  that the admin accepts during review (D2: `counseling.approval_requires_documents`, default on).
* D3 revised 2026-12-19. Managers may prepare drafts and credentials before center approval. Formal submission still follows center approval. Approving a center never
  approves its counselors, and the reverse.
* After approval, official fields are locked for the center (name, license, issuer, expiry, type)
  and the counselor (name, degree, license fields) (D4). Public-profile fields, methods and
  schedules stay editable. A renewed document is uploaded as a new document and reviewed alone.

```
Appointment

  member books ──▶ pending ──center confirms──▶ confirmed ──after start──▶ completed | no_show
                     │  └──center rejects──▶ rejected      │
                     └──member/center cancels──▶ cancelled ◀┘ (member: until N hours before)
  pending past its start time ──scheduler──▶ cancelled ("expired")
  center reschedules a pending/confirmed appointment to another free slot (status kept)
```

* **Bookable** = center `approved` + counselor `approved` + counselor `is_active` + neither
  license expired (D5) + method enabled + at least one free slot.
* Booking runs in one transaction: lock the counselor row, re-generate the slot server-side,
  check overlap with active appointments (including buffers), insert. `active_slot` is unique, so
  even a lost lock cannot store two active bookings for one counselor and start time.
* Online meeting details (link) are stored encrypted and shown only to the member, the counselor
  and the center after confirmation. `MeetingProvider` is an interface; the default provider uses
  the counselor's configured link, so real providers (Skyroom, Google Meet…) can be added later.
* Payment is not required (D6). `fee_rial` is informational only.

## 4. Access rules

| Who | Can |
|---|---|
| Center **owner** (the applicant) | Everything for their own center, including its team |
| Center **manager** | Everything for their own center except the team |
| Center **staff** | Appointments, schedules and methods of their own center; no application, documents, team, or case data |
| Counselor (with an account) | Their own appointments and the cases assigned to them (existing consent rules) |
| Admin `counseling.view` | Read centers, counselors, documents and appointments |
| Admin `counseling.manage` | Create and edit centers/counselors, upload documents, document types, assign center accounts, handle appointment exceptions |
| Admin `counseling.review` | Approve, reject, request information, suspend, reactivate |
| Member | Approved/bookable centers and counselors (public fields only); their own appointments |

Every center screen resolves the center from the signed-in user (`counseling_center_users`), never
from the request, and every record lookup is scoped by `center_id` (IDOR). Documents stream only
through `/counseling/documents/{document}` after a policy check; 404 for anyone else. Center users
cannot approve anything; approval actions require an admin permission.

## 5. Configuration (Admin → Settings → «مشاوره», and the document-types screen)

`counseling.online_enabled`, `counseling.in_person_enabled`, `counseling.default_session_minutes`
(50), `counseling.default_buffer_minutes` (10), `counseling.min_advance_hours` (12),
`counseling.max_advance_days` (30), `counseling.cancel_min_hours` (24),
`counseling.member_max_active` (3), `counseling.approval_requires_documents` (on),
`counseling.block_expired_license` (on), `counseling.max_document_kb` (5120). The time zone is
`APP_TIMEZONE` (default Asia/Tehran); dates are stored in it and shown in Jalali.

## 6. Notifications

In-app (`MemberNotice`) plus SMS templates editable in Admin → Notification templates. SMS texts
never contain names, documents or links to private data. Center application submitted → reviewers;
approved / rejected / more information → center owner and managers; counselor submitted / approved /
rejected / needs update → same; new booking → center; confirmed / rejected / cancelled /
rescheduled → member (and the counselor when they have an account).
