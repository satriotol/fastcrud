<?php

namespace Satriotol\Fastcrud\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Satriotol\Fastcrud\Models\Config;
use Satriotol\Fastcrud\Traits\RemovesFiles;

class ConfigController extends Controller
{
    use RemovesFiles;

    public const PER_PAGE = 15;

    public function __construct()
    {
        $this->middleware('permission:config-index|config-create|config-edit|config-delete', ['only' => ['index', 'show']]);
        $this->middleware('permission:config-create', ['only' => ['create', 'store']]);
        $this->middleware('permission:config-edit', ['only' => ['edit', 'update']]);
        $this->middleware('permission:config-create|config-edit', ['only' => ['generateKey']]);
        $this->middleware('permission:config-delete', ['only' => ['destroy']]);
    }

    public function index(Request $request)
    {
        $types = Config::types();

        $f = [
            'q' => trim((string) $request->query('q', '')),
            'type' => in_array($request->query('type'), $types, true) ? $request->query('type') : null,
            'encrypted' => in_array($request->query('encrypted'), ['1', '0'], true) ? $request->query('encrypted') : null,
            'has_key' => in_array($request->query('has_key'), ['1', '0'], true) ? $request->query('has_key') : null,
            'sort' => in_array($request->query('sort'), ['latest', 'updated', 'key', 'description'], true) ? $request->query('sort') : 'latest',
        ];

        $query = Config::query()
            ->when($f['q'] !== '', function ($q) use ($f) {
                $like = '%' . addcslashes($f['q'], '%_\\') . '%';
                $q->where(function ($w) use ($like) {
                    $w->where('config_key', 'like', $like)
                        ->orWhere('description', 'like', $like)
                        ->orWhere('uuid', 'like', $like)
                        // Nilai terenkripsi tidak ikut dicari (isinya ciphertext).
                        ->orWhere(fn ($v) => $v->where('is_encrypted', false)->where('config_value', 'like', $like));
                });
            })
            ->when($f['type'], fn ($q) => $q->where('type', $f['type']))
            ->when($f['encrypted'] !== null, fn ($q) => $q->where('is_encrypted', $f['encrypted'] === '1'))
            ->when($f['has_key'] === '1', fn ($q) => $q->whereNotNull('config_key'))
            ->when($f['has_key'] === '0', fn ($q) => $q->whereNull('config_key'));

        match ($f['sort']) {
            'updated' => $query->orderByDesc('updated_at')->orderByDesc('id'),
            'key' => $query->orderByRaw('config_key IS NULL')->orderBy('config_key'),
            'description' => $query->orderBy('description'),
            default => $query->latest('id'),
        };

        $configs = $query->paginate(self::PER_PAGE)->withQueryString();

        $byType = Config::query()->selectRaw('type, COUNT(*) as total')->groupBy('type')->pluck('total', 'type');

        $stats = [
            'total' => (int) $byType->sum(),
            'by_type' => $byType,
            'encrypted' => Config::where('is_encrypted', true)->count(),
            'without_key' => Config::whereNull('config_key')->count(),
            'recent' => Config::where('updated_at', '>=', now()->subDays(7))->count(),
            'last_updated' => Config::max('updated_at'),
        ];

        $typeMeta = Config::typeMeta();

        return view('fastcrud::config.index', compact('configs', 'types', 'typeMeta', 'stats', 'f'));
    }

    public function create()
    {
        $types = Config::types();
        $typeMeta = Config::typeMeta();

        return view('fastcrud::config.create', compact('types', 'typeMeta'));
    }

    public function store(Request $request)
    {
        Config::create($this->validatedData($request));

        return redirect(route('config.index'))->with('success', 'Config Berhasil Dibuat');
    }

    public function getConfig($uuid)
    {
        $config = Config::where('uuid', $uuid)->firstOrFail();

        // Nilai rahasia tidak boleh terbaca hanya dengan mengetahui UUID.
        abort_if($config->is_encrypted, 404);

        if ($config->type == 'url') {
            return redirect($config->config_value);
        } elseif ($config->isFileType()) {
            return redirect($config->asset_url);
        }

        return response($config->config_value);
    }

    public function edit($uuid)
    {
        $config = Config::where('uuid', $uuid)->firstOrFail();
        $types = Config::types();
        $typeMeta = Config::typeMeta();

        return view('fastcrud::config.create', compact('config', 'types', 'typeMeta'));
    }

    public function update(Request $request, $uuid)
    {
        $config = Config::where('uuid', $uuid)->firstOrFail();
        $config->update($this->validatedData($request, $config));

        return redirect(route('config.index'))->with('success', 'Config Berhasil Terupdate');
    }

    public function destroy($uuid)
    {
        Config::where('uuid', $uuid)->firstOrFail()->delete();

        return back()->with('success', 'Config Berhasil Dihapus');
    }

    public function clearCache()
    {
        Config::flushCache();

        return back()->with('success', 'Cache Config Berhasil Dibersihkan');
    }

    /**
     * AJAX: key unik hasil generate dari deskripsi.
     */
    public function generateKey(Request $request)
    {
        return response()->json([
            'key' => Config::generateKey(
                (string) $request->query('description', ''),
                $request->integer('ignore') ?: null
            ),
        ]);
    }

    private function validatedData(Request $request, ?Config $config = null): array
    {
        $type = $request->input('type');
        $isFile = Config::isFileTypeValue($type);
        $encrypt = $request->boolean('is_encrypted') && ! $isFile;

        // Saat edit config terenkripsi, value boleh kosong = pertahankan nilai lama.
        $canKeepSecret = $config && $config->is_encrypted && ! $config->isFileType() && ! $isFile;

        $valueRule = match (true) {
            $isFile && $type === 'image' => [$config && $config->isFileType() && $config->config_value ? 'nullable' : 'required', 'image', 'max:10240'],
            $isFile => [$config && $config->isFileType() && $config->config_value ? 'nullable' : 'required', 'file', 'max:10240'],
            $type === 'int' => [$canKeepSecret ? 'nullable' : 'required', 'integer'],
            $type === 'boolean' => [$canKeepSecret ? 'nullable' : 'required', 'in:true,false'],
            $type === 'url' => [$canKeepSecret ? 'nullable' : 'required', 'url', 'max:2048'],
            default => [$canKeepSecret ? 'nullable' : 'required', 'string'],
        };

        $validated = $request->validate([
            'key_mode' => ['required', 'in:auto,manual'],
            'config_key' => [
                'nullable', 'required_if:key_mode,manual', 'string', 'max:191', 'regex:' . Config::KEY_PATTERN,
                Rule::unique('configs', 'config_key')->ignore($config?->id),
            ],
            'description' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(Config::types())],
            'is_encrypted' => [
                'nullable', 'boolean',
                function ($attribute, $value, $fail) use ($isFile) {
                    if (filter_var($value, FILTER_VALIDATE_BOOLEAN) && $isFile) {
                        $fail('Tipe gambar/file tidak dapat dienkripsi.');
                    }
                },
            ],
            'config_value' => $valueRule,
        ], [
            'config_key.regex' => 'Key hanya boleh huruf kecil, angka, dan pemisah . _ - (contoh: app.name, mail_from).',
            'config_key.required_if' => 'Key wajib diisi pada mode manual.',
            'config_key.unique' => 'Key ini sudah dipakai config lain.',
        ], [
            'config_key' => 'key',
            'description' => 'deskripsi',
            'type' => 'tipe',
            'config_value' => 'value',
        ]);

        $data = [
            'description' => $validated['description'],
            'type' => $validated['type'],
            'config_key' => $validated['key_mode'] === 'manual'
                ? $validated['config_key']
                : Config::generateKey($validated['description'], $config?->id),
            'is_encrypted' => $encrypt,
        ];

        if ($isFile) {
            $data['config_value'] = $request->hasFile('config_value')
                ? $this->storeAsset($request->file('config_value'))
                : $config?->config_value;

            return $data;
        }

        $value = $request->input('config_value');

        if (($value === null || $value === '') && $canKeepSecret) {
            $value = $config->decryptedValue();

            if ($value === null) {
                throw ValidationException::withMessages([
                    'config_value' => 'Nilai lama tidak dapat didekripsi (APP_KEY mungkin berubah). Isi ulang value.',
                ]);
            }
        }

        $data['config_value'] = $encrypt ? Crypt::encryptString((string) $value) : $value;

        return $data;
    }

    private function storeAsset($file): string
    {
        return $file->store('config', config('fastcrud.asset_disk', 'public'));
    }
}
