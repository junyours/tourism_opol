<?php

namespace App\Http\Controllers\BarangayStaff;

use App\Http\Controllers\Controller;
use App\Models\BookingServiceStatus;
use App\Models\Service;
use App\Models\TourGuideBooking;
use App\Models\TouristAttraction;
use Carbon\Carbon;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    // Per-request memo of this barangay's spot / service ids.
    private ?array $scopeIds = null;

    private function scopeIds(): array
    {
        if ($this->scopeIds !== null) return $this->scopeIds;

        $barangayId = auth()->user()->barangay_id;

        return $this->scopeIds = [
            TouristAttraction::where('barangay_id', $barangayId)->pluck('id')->all(),
            Service::where('barangay_id', $barangayId)->pluck('id')->all(),
        ];
    }

    // ── Barangay-scoped base query ────────────────────────────
    // custom       → spot_ids contains one of this barangay's attractions
    // service_only → services contains one of this barangay's services
    // 'package' bookings are excluded (per instructor scope).
    private function scopedQuery()
    {
        [$spotIds, $serviceIds] = $this->scopeIds();

        return TourGuideBooking::whereIn('booking_type', ['custom', 'service_only'])
            ->where(function ($q) use ($spotIds, $serviceIds) {
                $q->where(function ($sub) use ($spotIds) {
                    $sub->where('booking_type', 'custom');
                    if ($spotIds) {
                        $sub->where(function ($spotQ) use ($spotIds) {
                            foreach ($spotIds as $spotId) {
                                $spotQ->orWhereJsonContains('spot_ids', $spotId);
                            }
                        });
                    } else {
                        $sub->whereRaw('1 = 0');
                    }
                })
                ->orWhere(function ($sub) use ($serviceIds) {
                    $sub->where('booking_type', 'service_only');
                    if ($serviceIds) {
                        $sub->where(function ($svcQ) use ($serviceIds) {
                            foreach ($serviceIds as $serviceId) {
                                $svcQ->orWhereJsonContains('services', $serviceId);
                            }
                        });
                    } else {
                        $sub->whereRaw('1 = 0');
                    }
                });
            });
    }

    // ── All filter-chip counts from ONE grouped query ─────────
    // (was ~11 separate scoped COUNT queries, each repeating the JSON scan)
    private function allCounts(string $type): array
    {
        $rows = $this->scopedQuery()
            ->selectRaw('booking_type, status, is_archived, COUNT(*) AS c')
            ->groupBy('booking_type', 'status', 'is_archived')
            ->get();

        $count = function (?string $t, string $status) use ($rows): int {
            $n = 0;
            foreach ($rows as $r) {
                if ($t && $t !== 'all' && $r->booking_type !== $t) continue;
                if ($status === 'archived') {
                    if (!$r->is_archived) continue;
                } else {
                    if ($r->is_archived) continue;
                    if ($status === 'all') {
                        if (in_array($r->status, ['rejected', 'cancelled'], true)) continue;
                    } elseif ($r->status !== $status) {
                        continue;
                    }
                }
                $n += (int) $r->c;
            }
            return $n;
        };

        $counts = [];
        foreach (['all', 'pending', 'paid', 'accepted', 'approved', 'completed', 'rejected', 'cancelled', 'archived'] as $s) {
            $counts[$s] = $count($type, $s);
        }

        return [$counts, $count];
    }

    private function asArray($v): array
    {
        if (is_string($v)) $v = json_decode($v, true);
        return is_array($v) ? $v : [];
    }

    // ── GET /barangay/bookings ─────────────────────────────────
    public function index(Request $request)
    {
        $status = $request->input('status', 'all');
        $type   = $request->input('type', 'all');
        $search = $request->input('search');

        $query = $this->scopedQuery()
            ->with(['tourist:id,full_name,email', 'tourGuide:id,full_name,email', 'package:id,name'])
            ->orderByDesc('created_at');

        if ($status === 'archived') {
            $query->where('is_archived', true);
        } elseif ($status === 'all') {
            $query->where('is_archived', false)
                  ->whereNotIn('status', ['rejected', 'cancelled']);
        } else {
            $query->where('is_archived', false)
                  ->where('status', $status);
        }

        if ($type !== 'all') {
            $query->where('booking_type', $type);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('tourist', fn($q) => $q->where('full_name', 'like', "%{$search}%"))
                  ->orWhereHas('tourGuide', fn($q) => $q->where('full_name', 'like', "%{$search}%"))
                  ->orWhere('payment_reference', 'like', "%{$search}%")
                  ->orWhere('paymongo_link_id', 'like', "%{$search}%")
                  ->orWhere('id', 'like', "%{$search}%");
            });
        }

        $bookings = $query->paginate(20)->withQueryString();

        [$counts, $count] = $this->allCounts($type);

        // 'package' deliberately excluded — see scopedQuery().
        $typeCounts = [
            'custom'       => $count('custom', $status),
            'service_only' => $count('service_only', $status),
        ];

        $this->decorate($bookings->getCollection());

        return view('barangay-staff.bookings.index', compact(
            'bookings', 'counts', 'typeCounts', 'status', 'type', 'search'
        ));
    }

    // ── Build every row's view-model with BATCHED lookups ─────
    // (was: 2-4 queries per table row inside the blade)
    private function decorate($items): void
    {
        // Collect ids across the whole page
        $serviceIds = [];
        $spotIds    = [];
        $customIds  = [];
        foreach ($items as $b) {
            $svc = $this->asArray($b->services);
            $serviceIds = array_merge($serviceIds, $svc);
            if ($b->booking_type === 'custom') {
                $customIds[] = $b->id;
                foreach ($this->asArray($b->itinerary) as $day) {
                    foreach (($day['spot_ids'] ?? []) as $sid) $spotIds[] = $sid;
                }
            }
        }

        $services = $serviceIds
            ? Service::whereIn('id', array_unique($serviceIds))
                ->get(['id', 'name', 'category_id', 'base_fare', 'price_per_km'])->keyBy('id')
            : collect();

        $spotNames = $spotIds
            ? TouristAttraction::whereIn('id', array_unique($spotIds))->pluck('name', 'id')
            : collect();

        $statusRows = $customIds
            ? BookingServiceStatus::whereIn('booking_id', $customIds)->get()->groupBy('booking_id')
            : collect();

        foreach ($items as $b) {
            $isCustom = $b->booking_type === 'custom';
            $svcIds   = $this->asArray($b->services);

            $paymentRef = $b->payment_reference ?? $b->paymongo_link_id;
            $typeLabel  = $isCustom ? 'Custom Tour' : 'Service Only';

            $serviceNamesLabel = $b->booking_type === 'service_only'
                ? collect($svcIds)->map(fn($id) => $services->get($id)?->name)->filter()->implode(' + ')
                : null;
            $pkgName = $serviceNamesLabel ?: ($b->package?->name ?? 'Custom Tour');
            if ($b->booking_type === 'service_only' && $serviceNamesLabel === '') $pkgName = $b->package?->name ?? 'Custom Tour';

            $meeting = null;
            if ($b->meeting_point) {
                $d = json_decode($b->meeting_point, true);
                $meeting = (is_array($d) && isset($d['distance_km']))
                    ? number_format($d['distance_km'], 1) . ' km route'
                    : $b->meeting_point;
            }

            // Itinerary (custom only)
            $days = [];
            if ($isCustom) {
                foreach ($this->asArray($b->itinerary) as $day) {
                    $days[] = [
                        'date'  => $day['date'] ?? null,
                        'spots' => collect($day['spot_ids'] ?? [])
                            ->map(fn($sid) => $spotNames->get($sid, 'Unknown Spot'))->values()->all(),
                    ];
                }
            }

            // Add-on services with their own status (custom only)
            $svcOut = [];
            if ($isCustom && $svcIds) {
                foreach ($statusRows->get($b->id, collect()) as $row) {
                    $svc = in_array($row->service_id, $svcIds) ? $services->get($row->service_id) : null;
                    if (!$svc) continue;

                    $isTransport = $svc->base_fare !== null || $svc->price_per_km !== null;
                    $isAcc       = (int) $svc->category_id === 23;

                    if ($isAcc) {
                        $when = $row->service_check_in
                            ? Carbon::parse($row->service_check_in)->format('M d, Y')
                              . ($row->service_check_out ? ' → ' . Carbon::parse($row->service_check_out)->format('M d, Y') : '')
                            : '—';
                    } else {
                        $when = $row->service_date ? Carbon::parse($row->service_date)->format('M d, Y') : '—';
                        if ($isTransport && $row->service_time) {
                            $when .= ' · ' . Carbon::createFromFormat('H:i', substr($row->service_time, 0, 5))->format('g:i A');
                        }
                        if ($isTransport && $row->service_distance_km !== null) {
                            $when .= ' · ' . number_format((float) $row->service_distance_km, 1) . ' km';
                        }
                    }

                    $svcOut[] = [
                        'name'   => $svc->name,
                        'kind'   => $isTransport ? 'transport' : ($isAcc ? 'stay' : 'other'),
                        'status' => $row->status,
                        'reason' => $row->rejection_reason,
                        'when'   => $when,
                    ];
                }
            }

            $badgeClass = match ($b->status) {
                'paid', 'partially_paid'     => 'badge-paid',
                'accepted', 'approved'       => 'badge-accepted',
                'completed'                  => 'badge-completed',
                'pending'                    => 'badge-pending',
                'pending_confirmation'       => 'badge-confirming',
                default                      => 'badge-cancelled',
            };
            $badgeLabel = match ($b->status) {
                'rejected'                 => 'Rejected',
                'cancelled'                => 'Cancelled',
                'paid', 'partially_paid'   => 'Paid',
                'approved'                 => 'Approved',
                'pending_confirmation'     => 'Confirming',
                default                    => ucfirst($b->status),
            };

            $bookingDate = Carbon::parse($b->booking_date);
            $createdAt   = Carbon::parse($b->created_at);

            $tourDate = ($isCustom && $b->end_date && Carbon::parse($b->end_date)->ne($bookingDate))
                ? $bookingDate->format('M d, Y') . ' – ' . Carbon::parse($b->end_date)->format('M d, Y')
                : $bookingDate->format('M d, Y');

            $deadline = ($b->booking_type === 'service_only' && $b->status === 'pending')
                ? $createdAt->copy()->addHours(12)->toIso8601String()
                : '';

            $reason = (in_array($b->status, ['rejected', 'cancelled'], true)
                || ($isCustom && ($b->guide_status ?? '') === 'rejected'))
                ? ($b->rejection_reason ?? '') : '';

            $guideKey = ($isCustom && in_array($b->status, ['pending', 'accepted', 'rejected'], true))
                ? ($b->guide_status ?? 'pending')
                : (($isCustom && $b->status === 'paid' && ($b->guide_status ?? '') === 'completed')
                    ? 'completed' : $b->status);

            $b->setAttribute('vm', [
                'typeCls'    => $isCustom ? 'type-custom' : 'type-service',
                'typeIcon'   => $isCustom ? 'map' : 'tools',
                'typeLabel'  => $typeLabel,
                'pkgName'    => $pkgName,
                'meeting'    => $meeting,
                'badgeClass' => $badgeClass,
                'badgeLabel' => $badgeLabel,
                'bookingDate'=> $bookingDate->format('M d, Y'),
                'createdDate'=> $createdAt->format('M d, Y'),
                'createdAgo' => $createdAt->diffForHumans(),
                'deadline'   => $deadline,
                'modal'      => [
                    'touristName'  => $b->tourist?->full_name ?? '—',
                    'touristEmail' => $b->tourist?->email ?? '',
                    'typeLabel'    => $typeLabel,
                    'packageName'  => $pkgName,
                    'meetingPoint' => $meeting ?? '',
                    'guideName'    => $b->tourGuide?->full_name ?? '',
                    'guideEmail'   => $b->tourGuide?->email ?? '',
                    'tourDate'     => $tourDate,
                    'submitted'    => $createdAt->format('M d, Y'),
                    'pax'          => (string) $b->group_size,
                    'total'        => number_format($b->total_price, 2),
                    'statusLabel'  => $badgeLabel,
                    'statusClass'  => $badgeClass,
                    'rejection'    => $reason,
                    'notes'        => $b->notes ?? '',
                    'bookingRef'   => (string) $b->id,
                    'paymentRef'   => $paymentRef ?? '',
                    'bookingType'  => $b->booking_type,
                    'deadline'     => $deadline,
                    'services'     => $svcOut,
                    'days'         => $days,
                    'guideKey'     => $guideKey,
                ],
            ]);
        }
    }
}