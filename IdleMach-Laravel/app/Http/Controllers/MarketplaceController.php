<?php

namespace App\Http\Controllers;

use App\Models\Machine;
use App\Models\MachineReservedPeriod;
use App\Support\BookingTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MarketplaceController extends Controller
{
    private const PER_PAGE = 6;

    private const HOME_PREVIEW = 3;

    private const SORTS = [
        'newest' => 'Newest machines',
        'rate-asc' => 'Hourly rate: low to high',
        'rate-desc' => 'Hourly rate: high to low',
        'name-asc' => 'Machine name: A to Z',
    ];

    private function options(): array
    {
        return [
            'types' => Machine::publiclyApproved()->distinct()->orderBy('machine_type')->pluck('machine_type'),
            'cities' => Machine::publiclyApproved()->distinct()->orderBy('city')->pluck('city'),
        ];
    }

    private function cards(): Builder
    {
        return Machine::publiclyApproved()
            ->with(['company:id,company_name', 'images' => fn ($images) => $images->ordered()])
            ->withCount(['weeklySchedules as weekly_windows_count' => fn ($hours) => $hours->where('is_active', true)])
            ->withAvg('publicReviews', 'rating');
    }

    public function home(): View
    {
        return view('public.home', $this->options() + [
            'machines' => $this->cards()->latest()->orderByDesc('id')->limit(self::HOME_PREVIEW)->get(),
            'buyer' => false,
        ]);
    }

    public function index(Request $request): Response
    {
        $buyer = $request->routeIs('buyer.*');
        $options = $this->options();
        $rate = ['nullable', 'numeric', 'regex:/^\d{1,8}(\.\d{1,2})?$/'];

        // Page is normalized separately: a bad page value must never turn a
        // valid discovery request into an error page.
        $requested = $request->query();
        unset($requested['page']);

        $validator = Validator::make($requested, [
            'keyword' => ['nullable', 'string', 'max:120'],
            'process' => ['nullable', 'string', Rule::in($options['types'])],
            'location' => ['nullable', 'string', Rule::in($options['cities'])],
            'min_rate' => $rate,
            'max_rate' => [...$rate, Rule::when(is_numeric($requested['min_rate'] ?? null), 'gte:min_rate')],
            'sort' => ['nullable', 'string', Rule::in(array_keys(self::SORTS))],
        ]);

        $invalid = $validator->fails();
        $filters = $invalid
            ? array_diff_key(array_intersect_key($requested, $validator->getRules()), $validator->failed())
            : $validator->validated();

        $query = $this->cards();
        if (! $invalid && filled($filters['keyword'] ?? null)) {
            $term = '%'.$filters['keyword'].'%';
            $query->where(function (Builder $match) use ($term) {
                foreach (['name', 'machine_type', 'brand', 'model', 'city', 'state', 'pincode', 'description'] as $column) {
                    $match->orWhereLike($column, $term);
                }
                $match->orWhereRelation('company', 'company_name', 'like', $term)
                    ->orWhereHas('specifications', fn ($spec) => $spec
                        ->whereLike('specification_name', $term)->orWhereLike('specification_value', $term));
            });
        }

        foreach (['process' => 'machine_type', 'location' => 'city'] as $key => $column) {
            if (isset($filters[$key])) {
                $query->where($column, $filters[$key]);
            }
        }
        if (isset($filters['min_rate'])) {
            $query->where('hourly_rate', '>=', $filters['min_rate']);
        }
        if (isset($filters['max_rate'])) {
            $query->where('hourly_rate', '<=', $filters['max_rate']);
        }

        match ($filters['sort'] ?? 'newest') {
            'rate-asc' => $query->orderBy('hourly_rate'),
            'rate-desc' => $query->orderByDesc('hourly_rate'),
            'name-asc' => $query->orderBy('name'),
            default => $query->latest(),
        };

        $machines = null;
        if (! $invalid) {
            $total = (clone $query)->count();
            $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
            $page = $this->normalizePage($request->query('page'), $lastPage);

            $machines = $query
                ->orderByDesc('id')
                ->paginate(self::PER_PAGE, ['*'], 'page', $page)
                ->appends($filters);
        }

        return response()->view($buyer ? 'buyer.explore-machines' : 'public.machines', $options + [
            'buyer' => $buyer, 'machines' => $machines, 'filters' => $filters, 'sorts' => self::SORTS,
            'problems' => $validator->errors(),
        ], $invalid ? 422 : 200);
    }

    /**
     * Resolve a safe 1-based page, ignoring malformed or out-of-range values.
     */
    private function normalizePage(mixed $page, int $lastPage): int
    {
        if (is_array($page) || ! is_scalar($page) || filter_var($page, FILTER_VALIDATE_INT) === false) {
            return 1;
        }

        $page = (int) $page;

        if ($page < 1) {
            return 1;
        }

        return min($page, $lastPage);
    }

    public function legacy(Request $request): Response|View
    {
        if (! $request->has('id')) {
            return $this->index($request);
        }
        $id = $request->query('id');
        abort_unless(is_string($id) && ctype_digit($id), 404);

        return $this->show($request, $id);
    }

    public function show(Request $request, string $machine): View
    {
        $today = BookingTime::todayString();
        $listing = Machine::publiclyApproved()->with([
            'company:id,company_name',
            'images' => fn ($images) => $images->ordered(),
            'specifications' => fn ($specs) => $specs->ordered(),
            'weeklySchedules' => fn ($hours) => $hours->where('is_active', true)->orderBy('day_of_week')->orderBy('start_time'),
            'availabilityExceptions' => fn ($hours) => $hours->where('exception_date', '>=', $today)->orderBy('exception_date')->orderBy('start_time'),
            'reservedPeriods' => fn ($hours) => $hours->where('status', MachineReservedPeriod::STATUS_ACTIVE)->where('reserved_date', '>=', $today)->orderBy('reserved_date')->orderBy('start_time'),
            'publicReviews' => fn ($reviews) => $reviews->latest('reviews.id'),
        ])->findOrFail($machine);

        return view('public.machine-details', [
            'machine' => $listing,
            'buyer' => $request->routeIs('buyer.*'),
            'photos' => $listing->images->map(fn ($image) => $image->url())->filter()->values(),
        ]);
    }
}
