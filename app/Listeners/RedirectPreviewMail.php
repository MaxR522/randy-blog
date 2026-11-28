<?php

namespace App\Listeners;

use App\Support\SitePreview;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Log;

/**
 * On the preview, every email (subscription confirmations, security alerts, test sends) goes to `BLOG_PREVIEW_MAIL_TO`
 * only, never to the subscribers of the copied database. Without that address the email is not sent at all.
 */
class RedirectPreviewMail
{
    public function handle(MessageSending $event): ?bool
    {
        if (! SitePreview::isEnabled()) {
            return null;
        }

        $address = SitePreview::mailTo();
        $headers = $event->message->getHeaders();

        if ($address === null) {
            Log::warning('Preview: email not sent, BLOG_PREVIEW_MAIL_TO is not set.', ['subject' => $event->message->getSubject()]);

            return false;
        }

        $headers->remove('Cc');
        $headers->remove('Bcc');
        $event->message->to($address);

        return null;
    }
}
