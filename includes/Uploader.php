<?php
// includes/Uploader.php

declare(strict_types=1);

/**
 * Secure upload service shared by every admin module (projects, media library,
 * achievements, documents).
 *
 * Images : real MIME check (finfo + getimagesize), size and pixel limits, re-encoded with GD
 *          (this strips metadata such as GPS and any hidden payload), downscaled to 2000 px, random file name.
 * PDFs   : real MIME + "%PDF-" signature, size limit, rejected if they contain JavaScript or launch actions.
 * Nothing the visitor-supplied name or extension says is trusted: the stored name is random
 * and the extension comes from our own allow-list.
 */
final class Uploader
{
    public const MAX_IMAGE_BYTES = 5242880;    // 5 MB
    public const MAX_PDF_BYTES   = 10485760;   // 10 MB

    private const MAX_SIDE    = 2000;
    private const MAX_PIXELS  = 16000000;      // 16 megapixels, keeps GD memory use safe
    private const IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    private static bool $cliTestMode = false;

    private function __construct() {}

    /** For command-line tests only. Has no effect on web requests. */
    public static function enableCliTestMode(): void
    {
        if (PHP_SAPI === 'cli') {
            self::$cliTestMode = true;
        }
    }

    public static function limitsHint(): string
    {
        return 'JPG, PNG or WebP up to ' . self::mb(self::MAX_IMAGE_BYTES) . ' MB (resized to ' . self::MAX_SIDE
            . ' px); PDF up to ' . self::mb(self::MAX_PDF_BYTES) . ' MB.';
    }

    /** True when the browser sent more data than PHP's post_max_size allows (PHP then empties $_POST and $_FILES). */
    public static function postTooLarge(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
            && $_POST === [] && $_FILES === []
            && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
    }

    /** A safe folder name: lowercase letters, digits, hyphen, underscore. */
    public static function folder(string $name): string
    {
        $folder = substr((string) preg_replace('/[^a-z0-9_-]/', '', strtolower(trim($name))), 0, 40);
        return $folder !== '' ? $folder : 'general';
    }

    /**
     * Turns $_FILES['field'] (single or multiple) into a plain list. Empty file slots are skipped.
     * @param array<string,mixed>|null $files
     * @return list<array{name:string,tmp_name:string,type:string,error:int,size:int}>
     */
    public static function normalize(?array $files): array
    {
        if ($files === null || !isset($files['name'], $files['tmp_name'], $files['error'])) {
            return [];
        }

        if (!is_array($files['name'])) {
            return ((int) $files['error'] === UPLOAD_ERR_NO_FILE) ? [] : [[
                'name' => (string) $files['name'], 'tmp_name' => (string) $files['tmp_name'],
                'type' => (string) ($files['type'] ?? ''), 'error' => (int) $files['error'], 'size' => (int) ($files['size'] ?? 0),
            ]];
        }

        $list = [];
        foreach (array_keys($files['name']) as $i) {
            if ((int) $files['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $list[] = [
                'name' => (string) $files['name'][$i], 'tmp_name' => (string) $files['tmp_name'][$i],
                'type' => (string) ($files['type'][$i] ?? ''), 'error' => (int) $files['error'][$i], 'size' => (int) ($files['size'][$i] ?? 0),
            ];
        }
        return $list;
    }

    public static function mimeOf(string $path): string
    {
        return (string) (new finfo(FILEINFO_MIME_TYPE))->file($path);
    }

    /** Display-safe original file name. */
    public static function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', '', $name));
        $name = mb_substr($name, 0, 200);
        return $name !== '' ? $name : 'upload';
    }

    /* ===================== Validation + processing (no database) ===================== */

    /**
     * @param array{name:string,tmp_name:string,type:string,error:int,size:int} $file
     * @return array{ok:bool,error:string,data?:string,ext?:string,mime?:string,width?:int,height?:int,original?:string}
     */
    public static function prepareImage(array $file): array
    {
        $label = self::cleanName((string) ($file['name'] ?? '')) . ': ';

        if (!extension_loaded('gd') || !function_exists('imagecreatefromstring')) {
            return ['ok' => false, 'error' => $label . 'the GD image extension is not enabled in php.ini.'];
        }

        $problem = self::checkUpload($file, self::MAX_IMAGE_BYTES);
        if ($problem !== null) {
            return ['ok' => false, 'error' => $label . $problem];
        }

        $tmp  = (string) $file['tmp_name'];
        $mime = self::mimeOf($tmp);

        if (!isset(self::IMAGE_TYPES[$mime])) {
            return ['ok' => false, 'error' => $label . 'only JPG, PNG and WebP images are allowed.'];
        }
        if ($mime === 'image/webp' && !(function_exists('imagewebp') && function_exists('imagecreatefromwebp'))) {
            return ['ok' => false, 'error' => $label . 'this PHP installation cannot process WebP images. Use JPG or PNG.'];
        }

        $info = @getimagesize($tmp);
        if ($info === false || (int) $info[0] < 1 || (int) $info[1] < 1 || (string) ($info['mime'] ?? '') !== $mime) {
            return ['ok' => false, 'error' => $label . 'this is not a valid image.'];
        }
        if ((int) $info[0] * (int) $info[1] > self::MAX_PIXELS) {
            return ['ok' => false, 'error' => $label . 'the image is too large in pixels (maximum 16 megapixels).'];
        }

        $raw = file_get_contents($tmp);
        $img = $raw !== false ? @imagecreatefromstring($raw) : false;
        unset($raw);
        if (!$img instanceof GdImage) {
            return ['ok' => false, 'error' => $label . 'the image could not be processed.'];
        }

        // Respect the camera's rotation flag before the metadata is thrown away
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif  = @exif_read_data($tmp);
            $angle = match (is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1) {
                3 => 180, 6 => -90, 8 => 90, default => 0,
            };
            if ($angle !== 0) {
                $rotated = imagerotate($img, $angle, 0);
                if ($rotated instanceof GdImage) {
                    $img = $rotated;
                }
            }
        }

        $w = imagesx($img);
        $h = imagesy($img);

        if (max($w, $h) > self::MAX_SIDE) {
            $scale = self::MAX_SIDE / max($w, $h);
            $nw    = max(1, (int) round($w * $scale));
            $nh    = max(1, (int) round($h * $scale));
            $dst   = imagecreatetruecolor($nw, $nh);
            if ($mime !== 'image/jpeg') {
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                imagefill($dst, 0, 0, (int) imagecolorallocatealpha($dst, 0, 0, 0, 127));
            }
            imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
            $img = $dst;
            $w   = $nw;
            $h   = $nh;
        }

        ob_start();
        if ($mime === 'image/jpeg') {
            imageinterlace($img, true);
            $ok = imagejpeg($img, null, 85);
        } elseif ($mime === 'image/png') {
            imagesavealpha($img, true);
            $ok = imagepng($img, null, 6);
        } else {
            imagesavealpha($img, true);
            $ok = imagewebp($img, null, 85);
        }
        $data = (string) ob_get_clean();
        unset($img);

        if (!$ok || $data === '') {
            return ['ok' => false, 'error' => $label . 'the image could not be re-encoded.'];
        }

        return [
            'ok' => true, 'error' => '', 'data' => $data, 'ext' => self::IMAGE_TYPES[$mime], 'mime' => $mime,
            'width' => $w, 'height' => $h, 'original' => self::cleanName((string) $file['name']),
        ];
    }

    /**
     * @param array{name:string,tmp_name:string,type:string,error:int,size:int} $file
     * @return array{ok:bool,error:string,data?:string,ext?:string,mime?:string,width?:null,height?:null,original?:string}
     */
    public static function preparePdf(array $file): array
    {
        $label = self::cleanName((string) ($file['name'] ?? '')) . ': ';

        $problem = self::checkUpload($file, self::MAX_PDF_BYTES);
        if ($problem !== null) {
            return ['ok' => false, 'error' => $label . $problem];
        }

        $tmp = (string) $file['tmp_name'];
        if (self::mimeOf($tmp) !== 'application/pdf') {
            return ['ok' => false, 'error' => $label . 'this is not a PDF file.'];
        }

        $data = file_get_contents($tmp);
        if ($data === false || !str_starts_with($data, '%PDF-')) {
            return ['ok' => false, 'error' => $label . 'this is not a valid PDF file.'];
        }
        if (stripos($data, '/JavaScript') !== false || stripos($data, '/Launch') !== false) {
            return ['ok' => false, 'error' => $label . 'PDFs that contain scripts or launch actions are not accepted. Export a plain PDF instead.'];
        }

        return [
            'ok' => true, 'error' => '', 'data' => $data, 'ext' => 'pdf', 'mime' => 'application/pdf',
            'width' => null, 'height' => null, 'original' => self::cleanName((string) $file['name']),
        ];
    }

    /* ===================== Saving ===================== */

    /**
     * Writes bytes to uploads/{folder}/ (public) or storage/private/{folder}/ (private) under a random name.
     * @return string|null the stored file name
     */
    public static function writeFile(string $data, string $folder, string $ext, bool $private): ?string
    {
        if (!in_array($ext, ['jpg', 'png', 'webp', 'pdf'], true)) {
            return null;
        }

        $dir = self::baseDir($private) . '/' . self::folder($folder);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return null;
        }
        if (!$private) {
            self::protectUploads();
        }

        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        $done = @file_put_contents($dir . '/' . $name, $data, LOCK_EX);

        return $done === strlen($data) ? $name : null;
    }

    /**
     * Saves a prepared file and records it in the media table.
     * @param array<string,mixed> $prepared result of prepareImage()/preparePdf() with ok = true
     * @return array{ok:bool,error:string,media_id:int|null}
     */
    public static function store(array $prepared, string $folder, bool $private, string $alt = '', ?int $adminId = null): array
    {
        $folder = self::folder($folder);
        $name   = self::writeFile((string) $prepared['data'], $folder, (string) $prepared['ext'], $private);

        if ($name === null) {
            return ['ok' => false, 'error' => 'The file could not be saved on the server (check folder permissions).', 'media_id' => null];
        }

        try {
            $id = Database::insert(
                'INSERT INTO media (original_name, stored_name, mime_type, file_size, width, height, alt_text, folder, visibility, uploaded_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    (string) $prepared['original'], $name, (string) $prepared['mime'], strlen((string) $prepared['data']),
                    $prepared['width'] ?? null, $prepared['height'] ?? null,
                    $alt !== '' ? mb_substr($alt, 0, 255) : null,
                    $folder, $private ? 'private' : 'public', $adminId,
                ]
            );
        } catch (Throwable $e) {
            @unlink(self::baseDir($private) . '/' . $folder . '/' . $name);
            error_log('Uploader::store: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'The file could not be recorded in the database.', 'media_id' => null];
        }

        return ['ok' => true, 'error' => '', 'media_id' => $id];
    }

    /** @return array{ok:bool,error:string,media_id:int|null} */
    public static function image(array $file, string $folder, string $alt = '', ?int $adminId = null): array
    {
        $prepared = self::prepareImage($file);
        return $prepared['ok']
            ? self::store($prepared, $folder, false, $alt, $adminId)
            : ['ok' => false, 'error' => $prepared['error'], 'media_id' => null];
    }

    /** @return array{ok:bool,error:string,media_id:int|null} */
    public static function pdf(array $file, string $folder, bool $private, ?int $adminId = null): array
    {
        $prepared = self::preparePdf($file);
        return $prepared['ok']
            ? self::store($prepared, $folder, $private, '', $adminId)
            : ['ok' => false, 'error' => $prepared['error'], 'media_id' => null];
    }

    /**
     * Replaces the content of an existing media row (same id, so every place that uses it updates).
     * @param array<string,mixed> $prepared
     * @return array{ok:bool,error:string}
     */
    public static function replace(int $id, array $prepared): array
    {
        $row = Database::fetchOne('SELECT * FROM media WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($row === null) {
            return ['ok' => false, 'error' => 'That file no longer exists.'];
        }

        $private = ($row['visibility'] === 'private');
        $oldPath = self::path($row);
        $name    = self::writeFile((string) $prepared['data'], (string) $row['folder'], (string) $prepared['ext'], $private);
        if ($name === null) {
            return ['ok' => false, 'error' => 'The new file could not be saved on the server.'];
        }

        try {
            Database::execute(
                'UPDATE media SET stored_name = ?, mime_type = ?, file_size = ?, width = ?, height = ?, original_name = ? WHERE id = ?',
                [$name, (string) $prepared['mime'], strlen((string) $prepared['data']), $prepared['width'] ?? null, $prepared['height'] ?? null, (string) $prepared['original'], $id]
            );
        } catch (Throwable $e) {
            @unlink(self::baseDir($private) . '/' . self::folder((string) $row['folder']) . '/' . $name);
            error_log('Uploader::replace: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'The file could not be updated in the database.'];
        }

        if ($oldPath !== null) {
            @unlink($oldPath);
        }
        return ['ok' => true, 'error' => ''];
    }

    /** Moves a stored file to another folder (same visibility). The database row is NOT updated here. */
    public static function relocate(array $row, string $newFolder): bool
    {
        $old = self::path($row);
        if ($old === null) {
            return false;
        }

        $dir = self::baseDir($row['visibility'] === 'private') . '/' . self::folder($newFolder);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }
        if ($row['visibility'] !== 'private') {
            self::protectUploads();
        }

        return @rename($old, $dir . '/' . basename($old));
    }

    /** Removes a media row AND its file immediately (used to clean up after a failed save). */
    public static function discard(int $id): void
    {
        $row = Database::fetchOne('SELECT * FROM media WHERE id = ?', [$id]);
        if ($row === null) {
            return;
        }
        $path = self::path($row);
        if ($path !== null) {
            @unlink($path);
        }
        Database::execute('DELETE FROM media WHERE id = ?', [$id]);
    }

    /** Absolute path of a stored file, or null if the row looks unsafe or the file is missing. */
    public static function path(array $row): ?string
    {
        $name = basename((string) ($row['stored_name'] ?? ''));
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,118}$/', $name) !== 1) {
            return null;
        }

        $path = self::baseDir(($row['visibility'] ?? 'public') === 'private')
            . '/' . self::folder((string) ($row['folder'] ?? '')) . '/' . $name;

        return is_file($path) ? $path : null;
    }

    /* ===================== Internals ===================== */

    private static function baseDir(bool $private): string
    {
        return BASE_PATH . ($private ? '/storage/private' : '/uploads');
    }

    private static function mb(int $bytes): string
    {
        return (string) (int) round($bytes / 1048576);
    }

    /**
     * @param array<string,mixed> $file
     * @return string|null a problem description, or null if the upload itself looks fine
     */
    private static function checkUpload(array $file, int $maxBytes): ?string
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            return match ($error) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'the file is larger than the server allows.',
                UPLOAD_ERR_PARTIAL                        => 'the file was only partly uploaded. Please try again.',
                UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION => 'the server could not store the upload.',
                default                                   => 'the upload failed.',
            };
        }

        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || (!is_uploaded_file($tmp) && !(self::$cliTestMode && PHP_SAPI === 'cli'))) {
            return 'the upload could not be verified.';
        }

        $size = (int) @filesize($tmp);
        if ($size <= 0) {
            return 'the file is empty.';
        }
        if ($size > $maxBytes) {
            return 'the file is larger than ' . self::mb($maxBytes) . ' MB.';
        }
        return null;
    }

    /** Makes sure uploads/ can never execute scripts, even if one somehow got there. */
    private static function protectUploads(): void
    {
        $file = BASE_PATH . '/uploads/.htaccess';
        if (is_file($file)) {
            return;
        }

        $rules = "# Uploaded files must never run as scripts\n"
            . "Options -Indexes\n"
            . "<FilesMatch \"\\.(php|phtml|phar|php[0-9]?|pl|py|cgi|sh|bat|exe|asp|aspx|jsp)$\">\n    Require all denied\n</FilesMatch>\n";

        @file_put_contents($file, $rules, LOCK_EX);
    }
}
