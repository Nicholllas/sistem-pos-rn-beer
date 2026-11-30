<?php

use App\Models\FinanceCategory;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        FinanceCategory::seedDefaultOperationalCategories();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $codes = array_column(FinanceCategory::defaultOperationalCategories(), 'code');

        FinanceCategory::withTrashed()
            ->whereIn('code', $codes)
            ->where('is_system', false)
            ->whereDoesntHave('transactions')
            ->forceDelete();
    }
};
