<?php

namespace Satriotol\Fastcrud\Controllers;

use App\Http\Controllers\Controller;
use Satriotol\Fastcrud\Traits\CrudFunction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CrudController extends Controller
{
    use CrudFunction;
    /**
     * Guard-nya di callAction, bukan di konstruktor: Route::gatherMiddleware()
     * meng-instantiate controller cuma untuk membaca middleware-nya, jadi
     * abort() di konstruktor bikin halaman lain (maintenance, app-specs,
     * route:list) ikut kena 403 di production.
     */
    public function callAction($method, $parameters)
    {
        abort_unless(config('app.debug'), 403, 'Access denied');

        return parent::callAction($method, $parameters);
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return redirect()->route('crud.create');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $type = [
            'string' => "string",
            'integer' => 'integer',
            'longText' => 'longText',
            'unsignedBigInteger' => 'unsignedBigInteger',
            'boolean' => 'boolean',
            'date' => 'date'
        ];

        $models = $this->availableModels();

        return view('fastcrud::crud.create', compact('type', 'models'));
    }

    /**
     * Model di app/Models beserta kolom tabelnya, untuk pilihan relasi & kolom label.
     * Model yang tabelnya belum ada atau tidak bisa di-instantiate dilewati.
     *
     * @return array<string, string[]>
     */
    protected function availableModels(): array
    {
        $models = [];

        foreach (glob(app_path('Models/*.php')) ?: [] as $file) {
            $name = basename($file, '.php');
            $class = 'App\\Models\\' . $name;

            try {
                if (!is_subclass_of($class, Model::class)) {
                    continue;
                }
                $columns = Schema::getColumnListing((new $class)->getTable());
            } catch (\Throwable $e) {
                continue;
            }

            if ($columns) {
                $models[$name] = array_values($columns);
            }
        }

        ksort($models);

        return $models;
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'model' => ['required', 'string', 'max:64', 'alpha_dash'],
            'singular' => ['required', 'string', 'max:64', 'alpha_dash'],
            'table' => ['required', 'string', 'max:64', 'alpha_dash'],
            'indonesian_name' => ['required', 'string', 'max:64'],
            'columns' => ['required', 'array', 'min:1'],
            'columns.*.column_name' => ['required', 'string', 'max:64', 'alpha_dash'],
            'columns.*.column_name_view' => ['required', 'string', 'max:64'],
            'columns.*.type' => ['required', 'string'],
            'columns.*.nullable' => ['required', 'boolean'],
            'columns.*.is_file' => ['required', 'boolean'],
            'columns.*.is_minio' => ['required', 'boolean'],
            'columns.*.relation_model' => ['nullable', 'string'],
            'columns.*.relation_label' => ['nullable', 'string'],
            'sidebarLogo' => ['required', 'string', 'max:64'],
            'soft_delete' => ['nullable', 'boolean'],
        ], [
            'model.required' => 'Nama model wajib diisi.',
            'model.alpha_dash' => 'Nama model hanya boleh huruf, angka, tanda hubung atau underscore.',
            'model.max' => 'Nama model maksimal 64 karakter.',
            'singular.required' => 'Nama singular wajib diisi.',
            'singular.max' => 'Nama singular maksimal 64 karakter.',
            'table.required' => 'Nama tabel wajib diisi.',
            'table.max' => 'Nama tabel maksimal 64 karakter.',
            'columns.required' => 'Kolom wajib diisi minimal satu.',
            'columns.*.column_name.required' => 'Nama kolom wajib diisi.',
            'columns.*.column_name.max' => 'Nama kolom maksimal 64 karakter.',
            'columns.*.column_name_view.required' => 'Label kolom wajib diisi.',
            'columns.*.column_name_view.max' => 'Label kolom maksimal 64 karakter.',
            'columns.*.type.in' => 'Tipe kolom tidak valid.',
            'columns.*.nullable.boolean' => 'Nilai nullable harus berupa true/false.',
            'columns.*.is_file.boolean' => 'Nilai is_file harus berupa true/false.',
            'columns.*.is_minio.boolean' => 'Nilai is_minio harus berupa true/false.',
            'sidebarLogo.required' => 'Icon sidebar wajib diisi.',
            'sidebarLogo.max' => 'Nama icon sidebar maksimal 64 karakter.',
            'soft_delete.boolean' => 'Nilai soft delete harus berupa true/false.',

        ]);

        // Model & label relasi ditulis langsung ke kode hasil generate,
        // jadi hanya nilai dari daftar model/kolom yang benar-benar ada yang diterima.
        $models = $this->availableModels();
        foreach ($data['columns'] as $i => $column) {
            $model = $column['relation_model'] ?? null;
            $label = $column['relation_label'] ?? null;

            if ($column['type'] !== 'unsignedBigInteger' || !$model) {
                $data['columns'][$i]['relation_model'] = null;
                $data['columns'][$i]['relation_label'] = null;
                continue;
            }
            if (!isset($models[$model])) {
                throw ValidationException::withMessages([
                    "columns.$i.relation_model" => "Model relasi untuk kolom {$column['column_name']} tidak ditemukan.",
                ]);
            }
            if (!$label || !in_array($label, $models[$model], true)) {
                throw ValidationException::withMessages([
                    "columns.$i.relation_label" => "Kolom label untuk kolom {$column['column_name']} wajib dipilih dari kolom milik model $model.",
                ]);
            }
        }

        $data['plural'] = Str::plural($data['singular']);
        $data['soft_delete'] = $request->boolean('soft_delete');

        $this->createMigration($data);
        $this->generateModel($data);
        $this->generateController($data);
        $this->addRoute($data);
        $this->generateSidebar($data);
        $this->viewIndex($data);
        $this->viewCreate($data);
        $this->storePermission($data);
        $this->generateRepository($data);

        return back()->with('success', 'CRUD Berhasil Dibuat, silahkan jalankan command <code>php artisan migrate</code> untuk membuat tabel baru.');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        // Implement logic to show a resource
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        // Implement logic to show the edit form
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        // Implement logic to update a resource
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        // Implement logic to delete a resource
    }
}
