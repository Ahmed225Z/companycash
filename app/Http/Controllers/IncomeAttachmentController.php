<?php

namespace App\Http\Controllers;

use App\Domain\Income\Models\IncomeEntry;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The one way to read a collection's invoice or transfer receipt.
 *
 * The same reading as ExpenseAttachmentController (D-022): the private
 * disk, behind the login, and only for a movement that carries the file.
 * A movement in the trash still serves its file — the trash screen has to
 * be able to show what it would bring back.
 */
class IncomeAttachmentController extends Controller
{
    public function show(int $entry): StreamedResponse
    {
        $model = IncomeEntry::withTrashed()->findOrFail($entry);

        abort_if($model->attachment_path === null, 404);

        $disk = Storage::disk(IncomeEntry::ATTACHMENT_DISK);

        abort_unless($disk->exists($model->attachment_path), 404);

        return $disk->response($model->attachment_path);
    }
}
