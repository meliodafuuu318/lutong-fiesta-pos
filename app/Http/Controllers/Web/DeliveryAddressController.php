<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Delivery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeliveryAddressController extends Controller
{
    private const MIN_LENGTH = 2;
    private const MAX_LENGTH = 100;
    private const LIMIT = 8;

    /**
     * Distinct addresses from earlier deliveries that resemble what's being typed.
     * Addresses that start with the input come first, then ones that merely contain it;
     * within each group the most often used, then the most recent.
     */
    public function index(Request $request): JsonResponse
    {
        $typed = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $request->query('q', ''))), 0, self::MAX_LENGTH);

        if (mb_strlen($typed) < self::MIN_LENGTH) {
            return response()->json(['addresses' => []]);
        }

        // "!" is the LIKE escape character (portable across MySQL, PostgreSQL and SQLite), so the
        // input's own %, _ and ! match literally instead of acting as wildcards.
        $needle = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $typed);

        // Case-insensitivity comes from the column's collation (MySQL's default). Wrapping the column in
        // LOWER() would stop the index on deliveries.address from being used.
        // Starts-with is a range scan on that index, so it runs first and on its own.
        $addresses = $this->matching("{$needle}%")->pluck('address');

        if ($addresses->count() < self::LIMIT) {
            $addresses = $addresses->merge(
                $this->matching("%{$needle}%")
                    ->whereNotIn('address', $addresses)
                    ->limit(self::LIMIT - $addresses->count())
                    ->pluck('address')
            );
        }

        return response()->json(['addresses' => $addresses->values()]);
    }

    private function matching(string $pattern): Builder
    {
        $like = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

        return Delivery::query()
            ->select('address')
            ->whereRaw("address {$like} ? ESCAPE '!'", [$pattern])
            ->groupBy('address')
            ->orderByRaw('COUNT(*) DESC')
            ->orderByRaw('MAX(id) DESC')
            ->limit(self::LIMIT);
    }
}
