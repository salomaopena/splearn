<?php

namespace App\Models;

use App\Courses\Course;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A certificate of completion. The name, title and workload are copied when it is issued: it stays the same if the course
 * or the account changes. Anyone with the code can check it.
 *
 * @property int $id
 * @property int $user_id
 * @property string $code 12 characters, without dashes
 * @property string $course_slug
 * @property string $student_name
 * @property string|null $instructor
 * @property float $hours
 * @property int $lessons
 * @property \Illuminate\Support\Carbon $issued_at
 * @property \Illuminate\Support\Carbon|null $revoked_at
 */
class Certificate extends Model
{
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';   // no 0/O, 1/I/L: easy to read aloud and type

    private const LENGTH = 12;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'revoked_at' => 'datetime', 'hours' => 'float', 'lessons' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** About 59 random bits: impossible to guess, short enough to type. */
    public static function newCode(): string
    {
        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }

    /** Finds a code typed by a person: dashes, spaces and small letters are fine. */
    public static function findCode(string $typed): ?self
    {
        $code = strtoupper((string) preg_replace('/[\s-]+/', '', $typed));

        return preg_match('/^['.self::ALPHABET.']{'.self::LENGTH.'}$/D', $code) ? self::where('code', $code)->first() : null;
    }

    public static function ownedBy(User $user, Course $course): ?self
    {
        return self::where('user_id', $user->id)->where('course_slug', $course->slug)->first();
    }

    /** XXXX-XXXX-XXXX */
    public function formattedCode(): string
    {
        return implode('-', str_split($this->code, 4));
    }

    /** Title of the course on the day it was issued. */
    public function title(): string
    {
        $title = json_decode($this->course_title, true);

        return tr(is_array($title) || is_string($title) ? $title : $this->course_title);
    }

    /** The address printed on it. */
    public function publicUrl(): string
    {
        return mail_route('certificate.show', ['code' => $this->formattedCode()]);
    }
}
