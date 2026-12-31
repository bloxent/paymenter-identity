<?php

namespace Paymenter\Extensions\Others\BloxentIdentity;

use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\BloxentIdentity\Models\File;
use Paymenter\Extensions\Others\BloxentIdentity\Models\Proof;

/** Pictures of papers: locked with the key of the shop from the first moment, outside of everything the web server shows. */
final class Papers
{
    public const int MOST = 8 * 1024 * 1024;

    public const array KINDS = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    public static function folder(): string
    {
        return storage_path('app/bxidentity');
    }

    /** What is in the file decides, not its name. */
    public static function read(UploadedFile $file): array
    {
        if (! $file->isValid() || $file->getSize() < 100 || $file->getSize() > self::MOST) {
            throw new Refused($file->isValid() && $file->getSize() < 100 ? 'file_broken' : 'file_big');
        }
        $bytes = (string) file_get_contents($file->getRealPath());
        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (! in_array($mime, self::KINDS, true)) {
            throw new Refused('file_kind');
        }
        if ($mime === 'application/pdf') {
            return [$mime, $bytes];
        }
        $size = @getimagesizefromstring($bytes);
        if (! $size || $size[0] < 200 || $size[1] < 200 || $size[0] > 12000 || $size[1] > 12000) {
            throw new Refused('file_broken');
        }

        return [$mime, $mime === 'image/jpeg' ? self::bare($bytes) : $bytes];
    }

    /** A picture without the place and the device it was taken with. */
    public static function bare(string $jpeg): string
    {
        $out = "\xFF\xD8";
        for ($at = 2, $end = strlen($jpeg); $at + 4 <= $end && $jpeg[$at] === "\xFF";) {
            $mark = ord($jpeg[$at + 1]);
            if ($mark === 0xFF) {
                $at++;

                continue;
            }
            if ($mark === 0xDA) {
                return $out.substr($jpeg, $at);
            }
            $long = unpack('n', $jpeg, $at + 2)[1] + 2;
            if (($mark < 0xE1 || $mark > 0xEF || $mark === 0xEE) && $mark !== 0xFE) {
                $out .= substr($jpeg, $at, $long);
            }
            $at += $long;
        }

        throw new Refused('file_broken');
    }

    public static function keep(Proof $proof, int $ask, string $mime, string $bytes): File
    {
        $folder = self::folder();
        is_dir($folder) || mkdir($folder, 0700, true);
        $name = Str::random(40);
        if (file_put_contents("$folder/$name", Crypt::encrypt($bytes, false)) === false) {
            throw new Refused('failed');
        }
        chmod("$folder/$name", 0600);

        return File::create(['proof_id' => $proof->id, 'ask' => $ask, 'path' => $name, 'mime' => $mime, 'size' => strlen($bytes)]);
    }

    public static function bytes(File $file): ?string
    {
        $path = self::folder().'/'.basename($file->path);

        return is_file($path) ? Crypt::decrypt(file_get_contents($path), false) : null;
    }

    public static function drop(Proof $proof): void
    {
        foreach ($proof->files()->get() as $file) {
            self::burn($file->path);
            $file->delete();
        }
    }

    public static function burn(string $name): void
    {
        $path = self::folder().'/'.basename($name);
        is_file($path) && unlink($path);
    }

    /** Files nobody knows any more, for example of a deleted account. */
    public static function sweep(): int
    {
        $gone = 0;
        foreach (glob(self::folder().'/*') ?: [] as $path) {
            if (filemtime($path) < time() - 3600 && ! DB::table('ext_bxidentity_files')->where('path', basename($path))->exists()) {
                unlink($path);
                $gone++;
            }
        }

        return $gone;
    }
}
