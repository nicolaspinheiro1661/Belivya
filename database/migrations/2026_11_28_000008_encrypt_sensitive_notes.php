<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * LGPD: free-text notes can hold health information about clients
     * (allergies, conditions), a sensitive category. They are never searched,
     * so they are encrypted at the application level with APP_KEY (model
     * "encrypted" casts). Existing plaintext values are encrypted here.
     */
    private const array COLUMNS = [
        'customers' => 'notes',
        'appointments' => 'notes',
        'financial_transactions' => 'notes',
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            DB::table($table)->whereNotNull($column)->orderBy('id')->chunkById(500, function ($rows) use ($table, $column): void {
                foreach ($rows as $row) {
                    if ($this->isEncrypted($row->{$column})) {
                        continue;
                    }

                    DB::table($table)->where('id', $row->id)->update([$column => Crypt::encryptString($row->{$column})]);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            DB::table($table)->whereNotNull($column)->orderBy('id')->chunkById(500, function ($rows) use ($table, $column): void {
                foreach ($rows as $row) {
                    if ($this->isEncrypted($row->{$column})) {
                        DB::table($table)->where('id', $row->id)->update([$column => Crypt::decryptString($row->{$column})]);
                    }
                }
            });
        }
    }

    private function isEncrypted(string $value): bool
    {
        try {
            Crypt::decryptString($value);

            return true;
        } catch (Throwable) {
            return false;
        }
    }
};
