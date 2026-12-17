@extends('layouts.app')

@section('content')
<div class="card">
  <div class="card-header"><h5 class="mb-0">Portal settings</h5></div>
  <div class="card-body">
    <form method="POST" action="{{ route('settings.portal.update') }}" class="row g-3">
      @csrf
      <div class="col-md-6">
        <label class="form-label">Portal Name</label>
        <input class="form-control @error('portal_name') is-invalid @enderror" name="portal_name" value="{{ old('portal_name', $portalName) }}" required>
        @error('portal_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
      </div>

      <div class="col-md-6">
        <label class="form-label d-block">Advanced features</label>
        <input type="hidden" name="advanced_mode" value="0">
        <div class="form-check form-switch">
          <input class="form-check-input" type="checkbox" role="switch" id="advanced_mode"
                 name="advanced_mode" value="1" @checked(old('advanced_mode', $advancedMode ? '1' : '0') === '1')>
          <label class="form-check-label" for="advanced_mode">
            Show users, permission sets, owner entities, tags, currencies &amp; FX and the audit log
          </label>
        </div>
        <div class="form-text">Off keeps the portal to what a single owner needs. Nothing is deleted; the pages are just hidden.</div>
      </div>

      <div class="col-md-6">
        <label class="form-label d-block">Bank statement import</label>
        <input type="hidden" name="bank_import_enabled" value="0">
        <div class="form-check form-switch">
          <input class="form-check-input" type="checkbox" role="switch" id="bank_import_enabled"
                 name="bank_import_enabled" value="1" @checked(old('bank_import_enabled', $bankImportEnabled ? '1' : '0') === '1')>
          <label class="form-check-label" for="bank_import_enabled">Match a bank statement (CSV) against the rent check</label>
        </div>
        <div class="form-text">Adds "Match bank statement" to Rent check. The file is read once and not stored.</div>
      </div>

      <div class="col-12"><h6 class="mt-3 mb-0">Reminders</h6><hr class="mt-1"></div>

      <div class="col-12">
        <input type="hidden" name="rent_reminders_enabled" value="0">
        <div class="form-check form-switch">
          <input class="form-check-input" type="checkbox" role="switch" id="rent_reminders_enabled"
                 name="rent_reminders_enabled" value="1" @checked(old('rent_reminders_enabled', $rentRemindersEnabled ? '1' : '0') === '1')>
          <label class="form-check-label" for="rent_reminders_enabled">
            Email me one daily list of rent waiting for my answer (only when something is new or due a repeat),
            plus a weekly digest of expired or expiring documents
          </label>
        </div>
      </div>

      <div class="col-md-6">
        <label class="form-label">Send reminders to</label>
        <input class="form-control @error('rent_reminder_email') is-invalid @enderror" name="rent_reminder_email"
               value="{{ old('rent_reminder_email', $rentReminderEmail) }}" placeholder="you@example.com, partner@example.com">
        @error('rent_reminder_email') <div class="invalid-feedback">{{ $message }}</div> @enderror
        <div class="form-text">
          Comma-separated. Leave blank to use every Admin user's email
          @if($fallbackRecipients) (currently: {{ implode(', ', $fallbackRecipients) }}) @endif.
        </div>
      </div>

      <div class="col-md-3">
        <label class="form-label">Rent due on day</label>
        <input type="number" min="1" max="28" class="form-control @error('rent_due_day') is-invalid @enderror"
               name="rent_due_day" value="{{ old('rent_due_day', $rentDueDay) }}" required>
        @error('rent_due_day') <div class="invalid-feedback">{{ $message }}</div> @enderror
        <div class="form-text">Day of the month expected payments are due (1–28).</div>
      </div>

      <div class="col-md-3">
        <label class="form-label">Repeat every (days)</label>
        <input type="number" min="1" max="30" class="form-control @error('rent_reminder_repeat_days') is-invalid @enderror"
               name="rent_reminder_repeat_days" value="{{ old('rent_reminder_repeat_days', $rentRepeatDays) }}" required>
        @error('rent_reminder_repeat_days') <div class="invalid-feedback">{{ $message }}</div> @enderror
        <div class="form-text">Until the payment is confirmed either way.</div>
      </div>

      <div class="col-md-3">
        <label class="form-label">Document warning (days)</label>
        <input type="number" min="1" max="365" class="form-control @error('doc_reminder_days') is-invalid @enderror"
               name="doc_reminder_days" value="{{ old('doc_reminder_days', $docReminderDays) }}">
        @error('doc_reminder_days') <div class="invalid-feedback">{{ $message }}</div> @enderror
        <div class="form-text">Documents expiring within this window appear in the Monday digest.</div>
      </div>

      <div class="col-12 form-text">
        Expected payments are created automatically each month from active rental agreements. Emails use the SMTP
        server under Settings → Email (SMTP); make sure it is enabled and tested.
      </div>

      <div class="col-12"><h6 class="mt-3 mb-0">Title deed import (AI)</h6><hr class="mt-1"></div>

      <div class="col-md-6">
        <label class="form-label">Anthropic API key</label>
        <input type="password" autocomplete="off" class="form-control @error('anthropic_api_key') is-invalid @enderror"
               name="anthropic_api_key" value="" placeholder="{{ $anthropicKeySet ? '•••••••• (saved — type to replace)' : ($anthropicKeyFromEnv ? 'Using ANTHROPIC_API_KEY from the server' : 'sk-ant-…') }}">
        @error('anthropic_api_key') <div class="invalid-feedback">{{ $message }}</div> @enderror
        <div class="form-text">
          Stored encrypted. Needed to read scanned title deeds (model: {{ $anthropicModel }}). Get one at console.anthropic.com.
        </div>
        @if($anthropicKeySet)
          <div class="form-check mt-1">
            <input class="form-check-input" type="checkbox" id="anthropic_api_key_clear" name="anthropic_api_key_clear" value="1">
            <label class="form-check-label small" for="anthropic_api_key_clear">Remove the saved key</label>
          </div>
        @endif
      </div>

      <div class="col-12">
        <button class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>
@endsection
