<?php

namespace App\Support;

/**
 * The preview copy at next.randy-donny.com (`BLOG_PREVIEW=true`): production code on a copy of the real data, which must
 * not act on the outside world. While it is on, search engines are kept out, every email goes to one address, the
 * newsletter is never sent, GA4 and IndexNow stay silent, and Cloudinary uploads go under their own folder while
 * nothing is deleted there (V1 still shows those files).
 */
class SitePreview
{
    /**
     * Cloudinary folder prefix of the files uploaded on the preview.
     */
    public const string CloudinaryFolderPrefix = 'next/';

    public static function isEnabled(): bool
    {
        return config()->boolean('blog.preview');
    }

    /**
     * The only address the preview mails, or null when none is set: the preview then sends nothing.
     */
    public static function mailTo(): ?string
    {
        $address = config('blog.preview_mail_to');

        return is_string($address) && filter_var($address, FILTER_VALIDATE_EMAIL) ? $address : null;
    }
}
