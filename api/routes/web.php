<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Email previews with sample data, for design review. Local development only.
Route::get('/dev/mail/{name?}', function (?string $name = null) {
    abort_unless(app()->isLocal(), 404);
    if ($name === null) {
        $links = collect(App\Support\MailPreviews::names())->map(fn ($n) => '<li><a href="/dev/mail/'.e($n).'">'.e($n).'</a></li>')->implode('');

        return response('<!DOCTYPE html><title>Email previews</title><ul style="font:15px/1.8 sans-serif">'.$links.'</ul>');
    }

    return response(App\Support\MailPreviews::render($name) ?? abort(404));
});
