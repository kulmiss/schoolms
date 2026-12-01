<?php

declare(strict_types=1);

namespace App\RecycleBin;

/**
 * A model that can sit in the recycle bin. Implemented with the traits
 * App\Models\Concerns\Recyclable + RecordsActivity + HasPublicId.
 */
interface RecyclableModel
{
    /**
     * Brings the row back from the recycle bin.
     *
     * @return bool
     */
    public function restore();

    /** What people see as the name of the thing. */
    public function activityLabel(): ?string;
}
