<?php

declare(strict_types=1);

namespace Modules\Exams\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Exams\Database\Factories\MarkSheetSaveFactory;

/**
 * A save that was applied to a mark sheet: the same save sent again changes nothing.
 *
 * @property int $id
 * @property int $mark_sheet_id
 * @property string $client_uuid
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(MarkSheetSaveFactory::class)]
class MarkSheetSave extends Model
{
    /** @use HasFactory<MarkSheetSaveFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'mark_sheet_id', 'client_uuid'];
}
