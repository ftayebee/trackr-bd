<?php

namespace App\Console\Commands;

use App\Support\MailPreviews;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

#[Signature('mail:preview {--dir= : Folder for the HTML files (default storage/app/mail-previews)}')]
#[Description('Render every customer email with sample data to HTML files')]
class PreviewMail extends Command
{
    public function handle(): int
    {
        $dir = $this->option('dir') ?: storage_path('app/mail-previews');
        File::ensureDirectoryExists($dir);

        foreach (MailPreviews::names() as $name) {
            File::put($path = "{$dir}/{$name}.html", MailPreviews::render($name));
            $this->line($path);
        }

        return self::SUCCESS;
    }
}
