<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\FollowUpMail;
use App\Services\FollowUps\Links;
use App\Services\FollowUps\Messages;
use App\Services\FollowUps\Texts;
use App\Support\AdminAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The words of the follow-up emails and SMS, edited per message and language. */
class FollowUpTextAdminController extends Controller
{
    /** What a preview fills the placeholders with. */
    private const SAMPLE = ['container' => 'Main site', 'host' => 'data.your-shop.com', 'workspace' => 'My shop'];

    public function index(): JsonResponse
    {
        return response()->json(['data' => ['locales' => Texts::LOCALES, 'messages' => Texts::forAdmin()]]);
    }

    public function update(Request $request, string $key, string $locale): JsonResponse
    {
        $parts = $this->parts($request, $key, $locale);
        $changed = Texts::save($key, $locale, $parts, $request->user());
        if ($changed) {
            AdminAudit::record('followup_text.updated', null, null, ['message' => $key, 'locale' => $locale, 'parts' => $changed]);
        }

        return response()->json(['data' => Texts::describe($key)]);
    }

    public function destroy(string $key, string $locale): JsonResponse
    {
        $this->find($key, $locale);
        if (Texts::reset($key, $locale)) {
            AdminAudit::record('followup_text.reset', null, null, ['message' => $key, 'locale' => $locale]);
        }

        return response()->json(['data' => Texts::describe($key)]);
    }

    /** The email and SMS as they would read with the typed texts, which are not saved. */
    public function preview(Request $request, string $key, string $locale): JsonResponse
    {
        $parts = $this->parts($request, $key, $locale);
        // The shared texts are shown inside the first reminder.
        $message = $key === Texts::SHARED ? 'unverified_1' : $key;
        $channels = Messages::CHANNELS[$message];
        $user = (new User)->forceFill(['name' => 'Rahim Uddin', 'email' => 'customer@example.com', 'locale' => $locale]);

        $preview = Texts::withDraft($key, $locale, $parts, fn () => [
            'subject' => in_array('email', $channels, true) ? Texts::line($message, 'subject', $locale, self::SAMPLE) : null,
            // A test copy: its unsubscribe link carries no token.
            'html' => in_array('email', $channels, true)
                ? (string) (new FollowUpMail($user, $message, self::SAMPLE + ['url' => Links::app()], test: true, urgent: in_array($message, Messages::URGENT, true)))->toMail($user)->render()
                : null,
            'sms' => in_array('sms', $channels, true) ? Texts::line($message, 'sms', $locale, self::SAMPLE + ['site' => Links::site(), 'url' => Links::app()]) : null,
        ]);

        return response()->json(['data' => $preview]);
    }

    /**
     * The typed texts, checked against the message's rules.
     *
     * @return array<string, string|null>
     */
    private function parts(Request $request, string $key, string $locale): array
    {
        $this->find($key, $locale);
        $parts = $request->validate(['parts' => ['required', 'array']])['parts'];

        $errors = [];
        foreach (Texts::errors($key, $parts) as $part => $message) {
            $errors["parts.{$part}"] = $message;
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $parts;
    }

    private function find(string $key, string $locale): void
    {
        abort_unless(Texts::has($key) && in_array($locale, Texts::LOCALES, true), 404);
    }
}
