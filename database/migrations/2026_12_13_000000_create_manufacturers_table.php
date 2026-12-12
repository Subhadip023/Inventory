<?php

use App\Models\Manufacturer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Guarded so a re-run (e.g. after a half-finished deploy) skips what exists.
        if (! Schema::hasTable('manufacturers')) {
            Schema::create('manufacturers', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('universal_products', 'manufacturer_id')) {
            Schema::table('universal_products', function (Blueprint $table) {
                $table->foreignId('manufacturer_id')->nullable()->after('manufacturer')
                    ->constrained('manufacturers')->nullOnDelete();
            });
        }

        // One manufacturer per distinct name (ignoring case, spacing, punctuation);
        // link every product not yet linked and tidy its name copy to the chosen
        // spelling. Manufacturers already in the table are reused.
        $ids = DB::table('manufacturers')->get(['id', 'name', 'slug'])
            ->mapWithKeys(fn ($m) => [$m->slug => ['id' => $m->id, 'name' => $m->name]])
            ->all();
        $now = now();
        DB::table('universal_products')->whereNotNull('manufacturer')->whereNull('manufacturer_id')->orderBy('id')
            ->select(['id', 'manufacturer'])
            ->chunkById(500, function ($rows) use (&$ids, $now) {
                foreach ($rows as $row) {
                    $name = Manufacturer::cleanName($row->manufacturer);
                    if ($name === null) {
                        DB::table('universal_products')->where('id', $row->id)->update(['manufacturer' => null]);

                        continue;
                    }
                    $slug = Manufacturer::slugFor($name);
                    if (! isset($ids[$slug])) {
                        $ids[$slug] = [
                            'id' => DB::table('manufacturers')->insertGetId(['name' => $name, 'slug' => $slug, 'created_at' => $now, 'updated_at' => $now]),
                            'name' => $name,
                        ];
                    }
                    DB::table('universal_products')->where('id', $row->id)
                        ->update(['manufacturer_id' => $ids[$slug]['id'], 'manufacturer' => $ids[$slug]['name']]);
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('universal_products', 'manufacturer_id')) {
            Schema::table('universal_products', function (Blueprint $table) {
                $table->dropConstrainedForeignId('manufacturer_id');
            });
        }
        Schema::dropIfExists('manufacturers');
    }
};
