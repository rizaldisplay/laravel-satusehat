<?php

namespace App\Http\Controllers;

use App\Actions\CreateVisit;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Practitioner;
use App\Models\SatuSehatLog;
use App\Models\Visit;
use App\Services\SatuSehat\FhirBuilder;
use App\Services\SatuSehat\SatuSehatClient;
use App\Services\SatuSehat\SatuSehatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * Halaman web untuk menguji integrasi SatuSehat secara manual.
 */
class TesterController extends Controller
{
    public function __construct(protected SatuSehatClient $client, protected SatuSehatService $service) {}

    public function dashboard(): View
    {
        try {
            $org = $this->client->get('Organization/'.$this->client->organizationId());
            $connection = ['ok' => true, 'organization' => $org['name'] ?? '-', 'organization_id' => $org['id'] ?? '-'];
        } catch (Throwable $e) {
            $connection = ['ok' => false, 'error' => $e->getMessage()];
        }

        return view('tester.dashboard', [
            'connection' => $connection,
            'fhirUrl' => $this->client->url('fhir'),
            'counts' => [
                'Pasien' => Patient::count(),
                'Nakes' => Practitioner::count(),
                'Lokasi' => Location::count(),
                'Kunjungan' => Visit::count(),
            ],
            'syncCounts' => Visit::selectRaw('sync_status, count(*) as total')->groupBy('sync_status')->pluck('total', 'sync_status'),
            'recentVisits' => Visit::with('patient')->latest()->limit(5)->get(),
        ]);
    }

    /* ---------------------------------------------------------------- Pencarian */

    public function lookup(Request $request): View
    {
        $result = null;
        $error = null;
        $type = $request->query('type');
        $query = trim((string) $request->query('q'));

        if ($type && $query !== '') {
            try {
                $result = match ($type) {
                    'patient' => $this->client->findPatientByNik($query),
                    'practitioner' => $this->client->findPractitionerByNik($query),
                    'kfa' => $this->client->searchKfa($query, 1, 20)['items']['data'] ?? [],
                    default => null,
                };
                if ($result === null || $result === []) {
                    $error = 'Data tidak ditemukan di SatuSehat.';
                }
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        return view('tester.lookup', compact('result', 'error', 'type', 'query'));
    }

    public function kfa(Request $request): JsonResponse
    {
        $keyword = trim((string) $request->query('q'));

        if (mb_strlen($keyword) < 3) {
            return response()->json([]);
        }

        $items = $this->client->searchKfa($keyword, 1, 15)['items']['data'] ?? [];

        return response()->json(collect($items)->map(fn ($i) => [
            'kfa_code' => $i['kfa_code'],
            'name' => $i['name'],
            'form_code' => $i['dosage_form']['code'] ?? null,
            'form_name' => $i['dosage_form']['name'] ?? null,
        ]));
    }

    /* ---------------------------------------------------------------- Master data */

    public function master(): View
    {
        return view('tester.master', [
            'locations' => Location::orderBy('name')->get(),
            'patients' => Patient::latest()->get(),
            'practitioners' => Practitioner::latest()->get(),
        ]);
    }

    public function storeLocation(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => 'required|string|max:50|unique:locations,code',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:255',
        ]);

        $location = Location::create($data);

        return $this->attempt(fn () => $this->service->registerLocation($location),
            "Lokasi '{$location->name}' terdaftar di SatuSehat.");
    }

    public function registerLocation(Location $location): RedirectResponse
    {
        return $this->attempt(fn () => $this->service->registerLocation($location),
            "Lokasi '{$location->name}' terdaftar di SatuSehat.");
    }

    public function storePatient(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nik' => 'required|digits:16',
            'name' => 'required|string|max:255',
            'medical_record_number' => 'nullable|string|max:50',
            'gender' => 'nullable|in:male,female',
            'birth_date' => 'nullable|date|before_or_equal:today',
        ]);

        $patient = Patient::updateOrCreate(['nik' => $data['nik']], $data);

        return $this->attempt(fn () => $this->service->resolvePatient($patient),
            "Pasien {$patient->name} disimpan dan IHS number ditemukan.");
    }

    public function storePractitioner(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nik' => 'required|digits:16',
            'name' => 'required|string|max:255',
        ]);

        $practitioner = Practitioner::updateOrCreate(['nik' => $data['nik']], $data);

        return $this->attempt(fn () => $this->service->resolvePractitioner($practitioner),
            "Nakes {$practitioner->name} disimpan dan IHS number ditemukan.");
    }

    public function resolvePatient(Patient $patient): RedirectResponse
    {
        return $this->attempt(fn () => $this->service->resolvePatient($patient), 'IHS number pasien ditemukan.');
    }

    public function resolvePractitioner(Practitioner $practitioner): RedirectResponse
    {
        return $this->attempt(fn () => $this->service->resolvePractitioner($practitioner), 'IHS number nakes ditemukan.');
    }

    /* ---------------------------------------------------------------- Kunjungan */

    public function visits(Request $request): View
    {
        return view('tester.visits.index', [
            'visits' => Visit::with(['patient', 'practitioner', 'location'])
                ->when($request->query('status'), fn ($q, $s) => $q->where('sync_status', $s))
                ->latest()
                ->paginate(20)
                ->withQueryString(),
        ]);
    }

    public function createVisit(): View
    {
        return view('tester.visits.create', [
            'patients' => Patient::orderBy('name')->get(),
            'practitioners' => Practitioner::orderBy('name')->get(),
            'locations' => Location::whereNotNull('satusehat_id')->orderBy('name')->get(),
            'nextRegistration' => 'REG-'.now()->format('Ymd-His'),
        ]);
    }

    public function storeVisit(Request $request, CreateVisit $createVisit): RedirectResponse
    {
        $data = validator(CreateVisit::prepare($request->all()), CreateVisit::rules())->validate();

        $visit = $createVisit->handle($data);

        if ($request->boolean('send_now') && $visit->finished_at) {
            return $this->attempt(fn () => $this->service->syncVisit($visit),
                'Kunjungan disimpan dan berhasil dikirim ke SatuSehat.',
                route('tester.visits.show', $visit));
        }

        return redirect()->route('tester.visits.show', $visit)->with('success', 'Kunjungan disimpan (belum dikirim).');
    }

    public function showVisit(Visit $visit, FhirBuilder $builder): View
    {
        $visit->load(['patient', 'practitioner', 'location', 'diagnoses', 'procedures', 'medications']);

        try {
            $bundle = $builder->visitBundle($visit)['bundle'];
        } catch (Throwable $e) {
            $bundle = ['error' => $e->getMessage()];
        }

        return view('tester.visits.show', [
            'visit' => $visit,
            'bundle' => $bundle,
            'verification' => session('verification'),
        ]);
    }

    public function syncVisit(Visit $visit): RedirectResponse
    {
        return $this->attempt(fn () => $this->service->syncVisit($visit), 'Berhasil dikirim ke SatuSehat.');
    }

    public function verifyVisit(Visit $visit): RedirectResponse
    {
        if (! $visit->satusehat_resources) {
            return back()->with('error', 'Kunjungan ini belum terkirim ke SatuSehat.');
        }

        $rows = $this->service->verifyVisit($visit);
        $missing = collect($rows)->where('found', false)->count();

        return back()
            ->with('verification', $rows)
            ->with($missing ? 'error' : 'success', $missing
                ? "{$missing} resource tidak ditemukan di SatuSehat."
                : 'Semua resource ('.count($rows).') ditemukan di server SatuSehat.');
    }

    /* ---------------------------------------------------------------- Log */

    public function logs(): View
    {
        return view('tester.logs', ['logs' => SatuSehatLog::latest('id')->paginate(25)]);
    }

    /* ---------------------------------------------------------------- Helper */

    protected function attempt(callable $action, string $success, ?string $redirect = null): RedirectResponse
    {
        $response = $redirect ? redirect($redirect) : back();

        try {
            $action();
        } catch (Throwable $e) {
            return $response->with('error', $e->getMessage());
        }

        return $response->with('success', $success);
    }
}
