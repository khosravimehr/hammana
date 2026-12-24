# Counseling workflow and verification map

Read [the existing design](COUNSELING-DESIGN.md) for schema, settings, state diagrams and notification targets. Source roots are app/Modules/Counseling (services and Livewire), app/Modules/Admin/Livewire and resources/views/counseling. The December 7 extension changes legacy records, so never replay it on a populated database for testing.

|Path and persistence|Baseline risk, dependency and test needed|
|---|---|
|Accounts/Register → RegistrationService → CenterApplications.openForApplicant → CounselingCenter and CenterUser owner. Admin CounselingAdmin → createByAdmin → same ApplicationForm and Team.|Verify SMS signup, draft persistence, manager assignment, cross-center denial and correction resubmission. Use CenterAccess for each action.|
|HandlesDocuments → CounselingDocuments → CounselingDocumentType and CounselingDocument → CounselingFileController|Test private disk, MIME rejection, scoped download, accepted document retention and changes to required types.|
|CounselorEditor → CounselorRegistry → Counselor belongs to center, optional user. Separate admin review pages → ApprovalWorkflow → CounselingStatusEvent.|Test draft center with multiple counselors, independent approvals, reviewer permission and hidden internal comments. Test suspension with open appointments.|
|Dashboard, Appointments calendar, CounselorSchedule and Holidays → ScheduleService → CounselorMethod, CounselorAvailability and CounselorScheduleException|Test weekly overlap, method flags, duration, breaks, extra hours and closure precedence. Preserve confirmed sessions when editing schedules.|
|CounselingPage, CenterProfile and CounselorBooking → AvailabilityService → AppointmentService → CounselingAppointment|Test discovery filters, expired licenses, Tehran time bounds, concurrent member and counselor requests, cross-method exclusion and stale eligibility. Unique active_slot only protects identical starts.|
|MyAppointments, center Appointments and CounselorCase → AppointmentService, MeetingProviders, CounselingNotifier|Test owner-only history, cancellation cutoff, encrypted confirmed links, status history and pending expiry. Serialize expiry with decisions. Pending reserves until scheduled start, cleanup every 15 minutes.|
|CounselorWorkspace and CounselorCase → CounselingService → CounselingCase, CounselingConsent and CounselingNote|Keep referral consent separate from appointment access. Recheck assignment and revocation when scheduling from a case.|

Center activity is represented by approved status under the existing schema. Counselors additionally require is_active. The existing document policy and booking limits are settings. No new provider or consultation charge is required.

## Implemented safeguards · 2026-12-19

- Owners and managers can prepare counselor drafts and private credentials during center review. Suspension blocks new manager-created drafts. Pending review locks uploads and deletions for that specific application. The original D3 submission gate remains pending product direction. Admin registration uses the same forms. Decisions require counseling.review and accepted documents when configured.
- Center and counselor states are draft, submitted, under review, needs information, approved, rejected and suspended. Review history includes actor, time, explanation and separate internal comments. Requesting corrections supports resubmission. Suspension preserves confirmations and sends follow-up notices to members and handlers. Pending bookings cannot be confirmed while ineligible.
- New requests lock the member, read-lock the center and write-lock the counselor before evaluating eligibility and member overlap. Case scheduling and rescheduling use the same order. Confirmation rechecks eligibility. Schedule writers lock the counselor or center. A closure intersecting a pending or confirmed booking requires explicit resolution first. Weekly schedule changes leave booked records intact. Rescheduling refuses duration changes.
- In-person locations use the center or configured address. Each method reserves its own trailing buffer. The configured provider supplies encrypted online links at confirmation. Confirmation, rejection, cancellation, completion, no-show and expiry use locked appointment state. Expiry releases active_slot and closes outstanding requested cases. Status transitions and notifications are separate from financial ledgers.

## Review and overnight scheduling · 2026-12-21

Direct approval uses the same required profile fields as submission, even when the document requirement is disabled. Document completeness remains configurable. Opening an already claimed submission does not record a second review transition. Review controls require counseling.review.

Extra hours spanning midnight keep their original session and break spacing. Each calendar day lists slots starting that day in the application time zone. A next-day closure blocks any session crossing into it. Overlapping windows for one method form a single interval starting at the earliest opening. Adjacent windows remain distinct.

## Local verification and integrations · 2026-12-21

Discovery and center profiles use Counselor::scheduledFor to match enabled methods to effective weekly hours or dated extra hours. The directory does not guarantee an open slot. AvailabilityService still checks closures and active reservations on submission. The calendar uses an exclusive week-end boundary. The booking card and fieldsets allow the date strip to scroll within mobile widths. Chrome confirmed the 375px layout, calendar navigation, booking redirect and PDF upload surviving a reload. The multi-process credential test covers both valid outcomes when an upload races a review. A replacement always remains pending.

## Credential upload handoff · 2026-12-21

This supersedes the earlier upload feedback entry. The preview received temporary files without a final save request. The exact client-side cause was not reproduced in isolated Chrome. The shared document partial now posts a single authenticated, CSRF-protected multipart request to counseling.document.upload. CounselingFileController scopes the application and calls CounselingDocuments. Livewire refreshes the list only after persistence. A network timeout clears progress and prompts verification before retrying. HandlesDocuments still manages listing and deletion. No schema or permission changes.

Both reported PDFs passed in isolated Chrome, including success feedback and persistence after reload. The updated ReviewTest covers invalid content, successful uploads and cross-center denial. Counseling suite passed 23 tests with 174 assertions. No test uploads were attached to the user's preview records.
### Appointment contact numbers

The member booking form discloses phone sharing before submission. The member sees the number again in My Appointments and can stop or enable sharing per appointment. Only the operational center's owner and managers see a click-to-call number in pending and upcoming lists. Pending access ends at the scheduled start, confirmed access at the end. Cancellation, rejection and completion hide the number. Revoking linked case consent also clears sharing. Earlier and case-created appointments default to private. The nullable contact_shared_at field records sharing without duplicating mobile numbers.
