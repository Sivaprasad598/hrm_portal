<?php

namespace AppModules\JoiningForms\Models;

use App\Models\BaseModel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;

/** A document attached to a joining form; the file is encrypted and outside the public folder. */
class JoiningFormFile extends BaseModel
{
    protected $table = 'joining_form_files';

    protected $guarded = ['id'];

    protected $hidden = ['path'];

    public const MIMES = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];

    public function fullPath(): string
    {
        return storage_path('app/joining-forms/' . $this->path);
    }

    public function content(): string
    {
        return Crypt::decryptString((string) File::get($this->fullPath()));
    }

    public function put(string $content): void
    {
        File::ensureDirectoryExists(dirname($this->fullPath()), 0750);

        if (File::put($this->fullPath(), Crypt::encryptString($content)) === false) {
            throw new \RuntimeException('The file could not be saved.');
        }
    }

    public function respond()
    {
        abort_unless(is_file($this->fullPath()), 404);

        return response($this->content(), 200, [
            'Content-Type' => $this->mime,
            'Content-Disposition' => 'inline; filename="' . str_replace(['"', "\r", "\n", '\\'], '', $this->filename) . '"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
