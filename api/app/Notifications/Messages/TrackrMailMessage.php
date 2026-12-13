<?php

namespace App\Notifications\Messages;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Every customer email is built with this: Laravel's mail message plus the line that tells
 * the reader why they got it (shown above the footer) and an optional summary table.
 */
class TrackrMailMessage extends MailMessage
{
    public function reason(string $why): static
    {
        $this->viewData['reason'] = $why;

        return $this;
    }

    /** "Hi Ada," for a user; "Hello," for a bare address (an invitation, an alert channel). */
    /** Text someone else typed (a name) shown literally: Markdown punctuation can't make links or formatting. */
    public static function literal(string $text): string
    {
        // < and > are already HTML-escaped by Blade, so they can't form autolinks or tags.
        return preg_replace('/([\\\\`*_{}\[\]()#+!|~])/', '\\\\$1', $text);
    }

    public function greetingFor(object $notifiable): static
    {
        $first = $notifiable instanceof User ? trim(strtok($notifiable->name, ' ') ?: '') : '';

        return $this->greeting($first !== '' ? 'Hi '.self::literal($first).',' : 'Hello,');
    }

    /**
     * A two-column table of facts (label => value) shown after the opening lines.
     *
     * @param  array<string, string>  $rows
     */
    public function summary(array $rows): static
    {
        // Values land inside a Markdown table: a stray pipe would split a cell.
        $this->viewData['summary'] = array_map(fn ($v) => str_replace('|', '/', (string) $v), $rows);

        return $this;
    }
}
