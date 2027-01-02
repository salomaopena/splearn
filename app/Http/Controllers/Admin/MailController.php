<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

/** How e-mail is sent (docs/MAIL.md), and a test message. The password is never shown. */
class MailController extends Controller
{
    public function show(): View
    {
        $driver = self::driver();

        return view('admin.mail', [
            'driver' => $driver,
            'from' => config('mail.from'),
            'smtp' => config('mail.mailers.smtp'),
            'logged' => $driver === 'log' ? self::logged() : [],
        ]);
    }

    public function test(Request $request): RedirectResponse
    {
        $to = $request->validate(['to' => ['required', 'string', 'email:filter', 'max:190']], ['to' => __('auth.err_email')])['to'];
        $text = __('mail.test_body', ['name' => $request->user()->name, 'driver' => self::driver(), 'date' => now()->format('Y-m-d H:i')]);
        try {
            Mail::raw($text, fn (Message $message) => $message->to($to)->subject(__('mail.test_subject', ['app' => config('splearn.name')])));
            $flash = ['type' => 'success', 'message' => __('mail.test_ok', ['to' => $to])];
        } catch (\Throwable $e) {
            $password = (string) config('mail.mailers.smtp.password');
            $flash = ['type' => 'danger', 'message' => __('mail.test_fail', ['error' => $password === '' ? $e->getMessage() : str_replace([$password, base64_encode($password)], '***', $e->getMessage())])];
        }

        return to_route('admin.mail')->with('flash', $flash);
    }

    /** As in SP_MAIL_DRIVER: log, mail or smtp. */
    private static function driver(): string
    {
        return ['sendmail' => 'mail', 'smtp' => 'smtp'][config('mail.default')] ?? 'log';
    }

    /**
     * The last messages in the file of the "log" method, newest first: only to whom and the subject.
     *
     * @return list<array{at: string, to: string, subject: string}>
     */
    private static function logged(): array
    {
        $file = config('logging.channels.mail.path');
        if (! is_file($file)) {
            return [];
        }
        $end = (string) file_get_contents($file, offset: max(0, filesize($file) - 50000));
        preg_match_all('/^\[(\d{4}-\d\d-\d\d.\d\d:\d\d)[^\]]*\] \S+: From: .*?^To: ([^\r\n]*).*?^Subject: ([^\r\n]*(?:\R[ \t][^\r\n]*)*)/ms', $end, $found, PREG_SET_ORDER);

        return array_map(fn ($m) => ['at' => str_replace('T', ' ', $m[1]), 'to' => $m[2], 'subject' => mb_decode_mimeheader($m[3])], array_reverse(array_slice($found, -10)));
    }
}
