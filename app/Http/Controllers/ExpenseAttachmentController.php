<?php

namespace App\Http\Controllers;

use App\Domain\Expenses\Models\Expense;
use App\Livewire\Expenses\Form;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The one way to read an expense's attachment.
 *
 * Receipts and invoices are kept on the private disk rather than under
 * public/storage, so there is no URL to guess and nothing to leak by
 * being linked somewhere: the file is served from here, behind the login,
 * and only for an expense that actually carries it.
 *
 * A deleted expense's attachment is still served — the row is in the
 * trash, not gone, and the trash screen in P6.7 has to be able to show
 * what it is about to bring back.
 */
class ExpenseAttachmentController extends Controller
{
    public function show(int $expense): StreamedResponse
    {
        $model = Expense::withTrashed()->findOrFail($expense);

        abort_if($model->attachment_path === null, 404);

        $disk = Storage::disk(Form::DISK);

        // A path in the column whose file is no longer on disk is a 404,
        // not a 500: the row is readable, the receipt is simply not there.
        abort_unless($disk->exists($model->attachment_path), 404);

        return $disk->response($model->attachment_path);
    }
}
