<?php

use App\Jobs\PingIndexNow;
use App\MediaFolder;
use App\Models\Article;
use App\Support\Cloudinary\Cloudinary;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mime\Email;

/**
 * The preview at next.randy-donny.com runs as production on a copy of the real data.
 */
function enablePreview(?string $mailTo = 'auteur@exemple.fr'): void
{
    app()['env'] = 'production';
    config(['blog.preview' => true, 'blog.preview_mail_to' => $mailTo]);
}

/**
 * Send one email through the `array` mailer and return what reached the transport.
 *
 * @return list<Email>
 */
function sendThroughArrayMailer(): array
{
    config(['mail.default' => 'array']);

    Mail::raw('Bonjour', fn (Message $message) => $message->to('lecteur@exemple.fr')
        ->cc('copie@exemple.fr')
        ->bcc('cachee@exemple.fr')
        ->subject('Confirmez votre abonnement'));

    return app('mailer')->getSymfonyTransport()->messages()
        ->map(fn ($sent) => $sent->getOriginalMessage())
        ->values()
        ->all();
}

test('the preview is never indexed, even as production', function () {
    enablePreview();

    $this->get('/robots.txt')->assertSeeText("User-agent: *\nDisallow: /\n", escape: false);
    $this->get(route('privacy'))->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

test('production without the preview stays indexable', function () {
    $this->app['env'] = 'production';
    config(['blog.preview' => false]);

    expect($this->get('/robots.txt')->getContent())->not->toContain("Disallow: /\n");
    $this->get(route('privacy'))->assertHeaderMissing('X-Robots-Tag');
});

test('the preview sends every email to the preview address only', function () {
    enablePreview();

    $messages = sendThroughArrayMailer();

    expect($messages)->toHaveCount(1)
        ->and(array_map(fn ($address) => $address->getAddress(), $messages[0]->getTo()))->toBe(['auteur@exemple.fr'])
        ->and($messages[0]->getCc())->toBe([])
        ->and($messages[0]->getBcc())->toBe([]);
});

test('the preview sends no email when no preview address is set', function () {
    enablePreview(mailTo: null);

    expect(sendThroughArrayMailer())->toBe([]);
});

test('outside the preview, emails keep their recipients', function () {
    $messages = sendThroughArrayMailer();

    expect(array_map(fn ($address) => $address->getAddress(), $messages[0]->getTo()))->toBe(['lecteur@exemple.fr']);
});

test('the preview never loads the GA4 tag', function (bool $preview, ?string $expected) {
    config(['blog.preview' => $preview, 'services.google_analytics.measurement_id' => 'G-TEST123']);

    $this->get(route('privacy'))
        ->assertInertia(fn (Assert $page) => $page->where('analytics.measurementId', $expected));
})->with([
    'preview' => [true, null],
    'not preview' => [false, 'G-TEST123'],
]);

test('the preview announces nothing to IndexNow', function () {
    enablePreview();
    config(['services.indexnow.key' => 'cle-indexnow-1234']);
    Queue::fake([PingIndexNow::class]);

    Article::factory()->published()->create();

    expect(PingIndexNow::isEnabled())->toBeFalse();
    Queue::assertNotPushed(PingIndexNow::class);
});

test('the preview uploads to Cloudinary under next/', function (bool $preview, string $folder) {
    config(['services.cloudinary.url' => 'cloudinary://123456:s3cr3t@randy', 'blog.preview' => $preview]);
    Http::fake(['https://api.cloudinary.com/v1_1/randy/image/upload' => Http::response(['secure_url' => 'https://res.cloudinary.com/randy/image/upload/v1/a.jpg', 'width' => 10, 'height' => 10])]);

    app(Cloudinary::class)->upload(UploadedFile::fake()->image('a.jpg'), MediaFolder::Articles);

    Http::assertSent(fn (Request $request) => collect($request->data())->firstWhere('name', 'folder')['contents'] === $folder);
})->with([
    'preview' => [true, 'next/articles'],
    'not preview' => [false, 'articles'],
]);

test('the preview never deletes Cloudinary files, which V1 may still show', function () {
    config(['services.cloudinary.url' => 'cloudinary://123456:s3cr3t@randy', 'blog.preview' => true]);
    Http::fake();

    app(Cloudinary::class)->delete('https://res.cloudinary.com/randy/image/upload/v1/articles/a.jpg');

    Http::assertNothingSent();
});
