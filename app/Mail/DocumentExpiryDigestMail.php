<?php

namespace App\Mail;

use App\Models\AssetDocument;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class DocumentExpiryDigestMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  Collection<int, AssetDocument>  $documents
     * @param  Collection<int, array<string, mixed>>|null  $agreements  AgreementReminders::upcoming()
     */
    public function __construct(public Collection $documents, public int $days, public ?Collection $agreements = null)
    {
        $this->agreements ??= collect();
    }

    public function build()
    {
        $expired = $this->documents->filter(fn ($d) => $d->expires_at->isPast())->count();
        $soon = $this->documents->count() - $expired;

        $parts = [];
        if ($this->documents->isNotEmpty()) {
            $parts[] = sprintf('Documents: %d expired, %d expiring within %d days', $expired, $soon, $this->days);
        }
        if ($this->agreements->isNotEmpty()) {
            $parts[] = sprintf('%d agreement %s', $this->agreements->count(), $this->agreements->count() === 1 ? 'reminder' : 'reminders');
        }

        return $this->subject(implode(' · ', $parts))->view('emails.document_expiry_digest');
    }
}
