<?php

namespace App\Http\Cms;

use App\Domains\Account\AccountService;
use App\Domains\Cms\CmsController;
use App\Http\Cms\Data\Chart\DailyData;
use App\Http\Cms\Data\Chart\MonthlyData;
use App\Http\Cms\Data\OptionItemData;
use App\Http\Cms\Data\User\UserRowData;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Response;

class UserController extends CmsController
{
    protected string $componentPath = 'users';

    protected string $model = User::class;

    protected string $rowData = UserRowData::class;

    protected string $formData = UserRowData::class;

    protected string $requestData = UserRowData::class;

    protected string $route = 'users';

    public function index(Request $request): Response
    {
        $bannedFilter = $request->boolean('banned');

        $query = User::query()
            ->withExists('transactions')
            ->orderByDesc('created_at');

        if ($bannedFilter) {
            $query->onlyTrashed();
        } else {
            $query->withTrashed();
        }

        $extra = [
            'banned_filter' => $bannedFilter,
        ];

        // Show charts only on the first page without filters
        if ($request->integer('page', 1) === 1 && ! $bannedFilter && ! $request->filled('q')) {
            $extra['months'] = $this->getMonthlySignups();
            $extra['days'] = $this->getDailySignups();
        }

        if ($request->query('q')) {
            $query = $this->applySearch($request->query('q'), $query);
        }

        return $this->cmsIndex(query: $query, extra: $extra);
    }

    public function verifyEmail(User $user): RedirectResponse
    {
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        return back()->with('success', "L'adresse e-mail de {$user->name} a été vérifiée");
    }

    public function destroy(User $user): RedirectResponse
    {
        if ($user->isPremium()) {
            return back()->with('error', 'Impossible de bannir un utilisateur premium');
        }

        return $this->cmsDestroy(model: $user, message: "L'utilisateur {$user->name} a été banni");
    }

    public function forceDestroy(User $user, AccountService $account): RedirectResponse
    {
        if (! $account->permanentlyDeleteUser($user)) {
            return back()->with('error', 'Impossible de supprimer un utilisateur ayant des transactions');
        }

        return back()->with('success', "L'utilisateur {$user->name} a été supprimé");
    }

    public function search(Request $request): \Illuminate\Support\Collection
    {
        $search = $request->string('q')->trim()->toString();

        if ($search === '') {
            return collect([]);
        }

        $users = User::query()
            ->select(['id', 'name', 'email'])
            ->where(function (Builder $query) use ($search) {
                if (is_numeric($search)) {
                    $query->orWhere('id', (int) $search);

                    return;
                }

                $searchLike = "%{$search}%";

                $query
                    ->orWhereLike('name', $searchLike)
                    ->orWhereLike('email', $searchLike);
            })
            ->latest()
            ->limit(10)
            ->get();

        return OptionItemData::collect($users);

    }

    protected function applySearch(string $search, Builder $query): Builder
    {
        if (is_numeric($search)) {
            return $query->where('id', $search);
        }

        $search = '%'.$search.'%';

        return $query->where(fn (Builder $b) => $b->whereLike('email', $search)->orWhereLike('name', $search));
    }

    /**
     * @return array<DailyData>
     */
    private function getDailySignups(): array
    {
        $results = User::query()
            ->select(DB::raw('DATE(created_at) as date'), DB::raw('COUNT(*) as value'))
            ->where('created_at', '>=', now()->subDays(30))
            ->groupBy('date')
            ->orderBy('date')
            ->toBase()
            ->get();

        return $results->map(
            /** @param object{date: string, value: int} $row */
            fn (object $row) => new DailyData(
                date: $row->date,
                value: $row->value,
            )
        )->all();
    }

    /**
     * @return array<MonthlyData>
     */
    private function getMonthlySignups(): array
    {
        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            $monthExpr = DB::raw('EXTRACT(MONTH FROM created_at)::integer as month');
            $yearExpr = DB::raw('EXTRACT(YEAR FROM created_at)::integer as year');
        } else {
            $monthExpr = DB::raw("CAST(strftime('%m', created_at) AS INTEGER) as month");
            $yearExpr = DB::raw("CAST(strftime('%Y', created_at) AS INTEGER) as year");
        }

        $results = User::query()
            ->select($monthExpr, $yearExpr, DB::raw('COUNT(*) as value'))
            ->where('created_at', '>=', now()->subMonths(24))
            ->groupBy('year', 'month')
            ->orderBy('year')
            ->orderBy('month')
            ->toBase()
            ->get();

        return $results->map(
            /** @param object{month: int, year: int, value: int} $row */
            fn (object $row) => new MonthlyData(
                month: $row->month,
                year: $row->year,
                value: $row->value,
            )
        )->all();
    }
}
