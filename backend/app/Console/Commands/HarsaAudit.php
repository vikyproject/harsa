<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Event;
use App\Models\Sponsor;
use App\Models\User;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Throwable;

class HarsaAudit extends Command
{
    protected $signature = 'harsa:audit
        {--production : Nilai seolah-olah aplikasi berjalan di produksi}
        {--deep : Periksa kata sandi bawaan pada semua akun (lambat)}';

    protected $description = 'Memeriksa kesiapan keamanan aplikasi dan menampilkan temuan beserta sarannya';

    /** @var array<int, array{0: string, 1: string, 2: string, 3: string}> */
    private array $rows = [];

    private bool $prod = false;

    public function handle(): int
    {
        $this->prod = $this->option('production') || app()->environment('production');
        $this->line($this->prod ? 'Mode penilaian: PRODUKSI' : 'Mode penilaian: pengembangan (tambahkan --production untuk melihat yang wajib berubah di produksi)');
        $this->newLine();

        foreach (['configuration', 'authentication', 'routes', 'network', 'files', 'data'] as $area) {
            try {
                $this->{$area}();
            } catch (Throwable $e) {
                $this->add('PERINGATAN', "Pemeriksaan \"{$area}\" tidak dapat dijalankan", $e->getMessage());
            }
        }

        return $this->report();
    }

    private function add(string $level, string $title, string $detail = '', string $fix = ''): void
    {
        $this->rows[] = [$level, $title, $detail, $fix];
    }

    // ---------------------------------------------------------------- konfigurasi

    private function configuration(): void
    {
        $debug = (bool) config('app.debug');
        $env = (string) config('app.env');

        if ($this->prod) {
            $debug
                ? $this->add('KRITIS', 'APP_DEBUG aktif', 'Halaman galat menampilkan isi kode, jalur berkas, dan variabel lingkungan.', 'Ubah APP_DEBUG=false di backend/.env.')
                : $this->add('OK', 'APP_DEBUG mati');
            $env === 'production'
                ? $this->add('OK', 'APP_ENV = production')
                : $this->add('PERINGATAN', "APP_ENV bukan production (nilainya \"{$env}\")", '', 'Ubah APP_ENV=production di backend/.env.');
            str_starts_with((string) config('app.url'), 'https://')
                ? $this->add('OK', 'APP_URL memakai HTTPS')
                : $this->add('PERINGATAN', 'APP_URL tidak memakai HTTPS', 'Nilainya: '.config('app.url'), 'Layani aplikasi lewat HTTPS dan sesuaikan APP_URL (Langkah 9.3).');
        } else {
            $this->add('INFO', "Mode pengembangan (APP_ENV={$env}, APP_DEBUG=".($debug ? 'true' : 'false').')', 'Wajar saat ini. Jalankan dengan --production untuk melihat yang harus berubah di produksi.');
        }

        blank(config('app.key'))
            ? $this->add('KRITIS', 'APP_KEY kosong', 'Tanpa kunci ini enkripsi dan tanda tangan tidak aman.', 'Jalankan php artisan key:generate.')
            : $this->add('OK', 'APP_KEY terisi');

        if (config('database.connections.mysql.password') === 'harsa_pass' || config('database.connections.mysql.username') === 'root') {
            $this->add($this->prod ? 'PERINGATAN' : 'INFO', 'Basis data memakai kredensial bawaan pengembangan', '', 'Pakai kata sandi acak yang kuat di produksi, dan jangan memakai akun root.');
        } else {
            $this->add('OK', 'Kredensial basis data bukan bawaan');
        }

        if (config('knowledge.auto_index')) {
            $this->add('INFO', 'Pengindeksan AI otomatis aktif', 'Isi dokumen non-rahasia dikirim ke Google Gemini. Pada kuota gratis, Google dapat memakainya untuk pengembangan produknya.', 'Pastikan dokumen sensitif ditandai Rahasia, atau setel KNOWLEDGE_AUTO_INDEX=false.');
        }
    }

    // ---------------------------------------------------------------- autentikasi

    private function authentication(): void
    {
        $expiration = config('sanctum.expiration');
        $expiration
            ? $this->add('OK', "Token kedaluwarsa setelah {$expiration} menit")
            : $this->add('PERINGATAN', 'Token masuk tidak pernah kedaluwarsa', 'Token yang bocor berlaku selamanya sampai pemiliknya keluar.', 'Setel SANCTUM_TOKEN_EXPIRATION (menit), misalnya 720.');

        $old = DB::table('personal_access_tokens')->where('created_at', '<', now()->subDays(30))->count();
        if ($old > 0) {
            $this->add('INFO', "{$old} token berumur lebih dari 30 hari", '', 'Jalankan php artisan sanctum:prune-expired --hours=24 bila masa berlaku sudah diatur.');
        }

        class_exists(\App\Rules\StrongPassword::class)
            ? $this->add('OK', 'Aturan kata sandi (8 sampai 64 karakter, huruf dan angka) tersedia')
            : $this->add('PERINGATAN', 'Aturan kata sandi kuat belum terpasang', '', 'Pasang aturan StrongPassword (Langkah validasi).');

        // Kata sandi bawaan atau lemah. Bcrypt lambat, jadi secara bawaan hanya akun Admin yang diperiksa.
        $common = array_values(array_filter(['sandi12345', 'password', 'password123', '12345678', '123456789', 'admin123', 'admin12345', 'harsa123', env('ADMIN_PASSWORD')]));
        $deep = (bool) $this->option('deep');
        $candidates = $deep ? array_slice($common, 0, 4) : $common;
        $users = $deep ? User::query()->get() : User::query()->where('role', 'admin')->get();

        if ($deep) {
            $this->line('Memeriksa kata sandi pada '.$users->count().' akun (bisa beberapa menit)...');
        }

        $weak = [];
        foreach ($users as $user) {
            foreach ($candidates as $plain) {
                if (Hash::check($plain, $user->password)) {
                    $weak[] = "{$user->email} ({$user->role})";
                    break;
                }
            }
        }

        $weak === []
            ? $this->add('OK', 'Tidak ada akun'.($deep ? '' : ' Admin').' dengan kata sandi bawaan atau lemah yang dikenal')
            : $this->add($this->prod ? 'KRITIS' : 'PERINGATAN', count($weak).' akun memakai kata sandi bawaan atau lemah', implode(', ', array_slice($weak, 0, 8)), 'Ganti kata sandinya lewat menu Users, dan hapus ADMIN_PASSWORD dari backend/.env setelah akun Admin dibuat. Wajib sebelum produksi.');

        $admins = User::query()->where('role', 'admin')->where('is_active', true)->count();
        if ($admins === 0) {
            $this->add('KRITIS', 'Tidak ada akun Admin yang aktif');
        } elseif ($admins > 3) {
            $this->add('INFO', "Ada {$admins} akun Admin aktif", 'Semakin banyak Admin, semakin luas hak akses penuh.', 'Batasi Admin pada yang benar-benar perlu.');
        } else {
            $this->add('OK', "{$admins} akun Admin aktif");
        }
    }

    // ---------------------------------------------------------------- rute

    private function routes(): void
    {
        $router = app('router');
        $unprotected = [];
        $total = 0;

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }
            $total++;

            $middleware = $router->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware());
            $hasAuth = collect($middleware)->contains(fn ($m) => is_string($m) && str_starts_with($m, Authenticate::class));

            if (! $hasAuth && $route->uri() !== 'api/v1/auth/login') {
                $unprotected[] = implode('|', $route->methods()).' /'.$route->uri();
            }
        }

        $unprotected === []
            ? $this->add('OK', "Seluruh {$total} rute API (selain masuk) memerlukan login")
            : $this->add('KRITIS', count($unprotected).' rute API tanpa autentikasi', implode(', ', array_slice($unprotected, 0, 8)), 'Pindahkan ke grup auth:sanctum di routes/api.php.');

        $sample = collect(Route::getRoutes())->first(fn ($r) => $r->uri() === 'api/v1/events' && in_array('GET', $r->methods(), true));
        $limited = $sample && collect($router->resolveMiddleware($sample->gatherMiddleware(), $sample->excludedMiddleware()))
            ->contains(fn ($m) => is_string($m) && str_starts_with($m, ThrottleRequests::class));

        $limited
            ? $this->add('OK', 'Pembatas laju aktif pada rute API umum')
            : $this->add('PERINGATAN', 'Rute API umum tanpa pembatas laju', '', 'Pasang throttle:harsa-api di bootstrap/app.php (Langkah 9.2.1).');

        $login = collect(Route::getRoutes())->first(fn ($r) => $r->uri() === 'api/v1/auth/login');
        $loginLimited = $login && collect($router->resolveMiddleware($login->gatherMiddleware(), $login->excludedMiddleware()))
            ->contains(fn ($m) => is_string($m) && str_starts_with($m, ThrottleRequests::class));
        $loginLimited
            ? $this->add('OK', 'Rute masuk dibatasi lajunya')
            : $this->add('KRITIS', 'Rute masuk tanpa pembatas laju', 'Kata sandi bisa ditebak tanpa batas.', 'Tambahkan ->middleware(\'throttle:10,1\') pada rute auth/login.');
    }

    // ---------------------------------------------------------------- jaringan

    private function network(): void
    {
        $origins = (array) config('cors.allowed_origins', []);
        in_array('*', $origins, true)
            ? $this->add($this->prod ? 'PERINGATAN' : 'INFO', 'CORS mengizinkan semua asal (*)', '', 'Buat config/cors.php dan isi CORS_ALLOWED_ORIGINS, atau kosongkan bila frontend dan API satu alamat.')
            : $this->add('OK', $origins === [] ? 'CORS tertutup (hanya satu alamat)' : 'CORS dibatasi: '.implode(', ', $origins));

        // Tanggapan sungguhan dari kernel HTTP: tanpa token, jadi hanya 401
        $response = app(HttpKernel::class)->handle(Request::create('/api/v1/auth/me', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']));
        $missing = array_filter(['X-Content-Type-Options', 'X-Frame-Options', 'Referrer-Policy'], fn ($h) => ! $response->headers->has($h));

        $missing === []
            ? $this->add('OK', 'Header keamanan terkirim (nosniff, X-Frame-Options, Referrer-Policy)')
            : $this->add('PERINGATAN', 'Header keamanan belum terkirim', 'Hilang: '.implode(', ', $missing), 'Pasang middleware SecurityHeaders (Langkah 9.2.1).');

        config('security.hsts')
            ? $this->add('OK', 'HSTS aktif')
            : $this->add($this->prod ? 'PERINGATAN' : 'INFO', 'HSTS belum aktif', 'Berguna setelah aplikasi dilayani lewat HTTPS.', 'Setel SECURITY_HSTS=true setelah HTTPS berjalan (Langkah 9.3).');
    }

    // ---------------------------------------------------------------- berkas

    private function files(): void
    {
        $root = realpath(Storage::disk('local')->path('')) ?: Storage::disk('local')->path('');
        $public = realpath(public_path()) ?: public_path();

        str_starts_with($root, $public)
            ? $this->add('KRITIS', 'Penyimpanan dokumen berada di dalam folder publik', $root, 'Pindahkan ke storage/app/private yang tidak dilayani web.')
            : $this->add('OK', 'Dokumen disimpan di luar folder publik');

        Storage::disk('public')->exists('documents')
            ? $this->add('KRITIS', 'Ada folder dokumen di disk publik', 'Dokumen di sana bisa diakses tanpa pemeriksaan hak akses.', 'Pindahkan ke disk local.')
            : $this->add('OK', 'Tidak ada dokumen di disk publik');

        $upload = $this->bytes((string) ini_get('upload_max_filesize'));
        $post = $this->bytes((string) ini_get('post_max_size'));
        ($upload >= 20 * 1024 * 1024 && $post >= 25 * 1024 * 1024)
            ? $this->add('OK', 'Batas unggah PHP selaras dengan aturan 20 MB (upload '.ini_get('upload_max_filesize').', post '.ini_get('post_max_size').')')
            : $this->add('PERINGATAN', 'Batas unggah PHP lebih kecil dari aturan 20 MB', 'upload_max_filesize='.ini_get('upload_max_filesize').', post_max_size='.ini_get('post_max_size'), 'Naikkan di konfigurasi PHP (minimal 20M dan 25M).');
    }

    private function bytes(string $value): int
    {
        $number = (int) $value;

        return match (strtoupper(substr(trim($value), -1))) {
            'G' => $number * 1024 ** 3,
            'M' => $number * 1024 ** 2,
            'K' => $number * 1024,
            default => $number,
        };
    }

    // ---------------------------------------------------------------- data

    private function data(): void
    {
        // Dokumen rahasia tidak boleh pernah punya potongan teks (itulah yang dikirim ke AI)
        $chunks = DocumentChunk::query()
            ->join('documents', 'documents.document_id', '=', 'document_chunks.document_id')
            ->where('documents.is_confidential', true)
            ->count();
        $chunks > 0
            ? $this->add('KRITIS', "{$chunks} potongan teks milik dokumen RAHASIA tersimpan di indeks AI", 'Potongan ini bisa dipakai menjawab pertanyaan di Knowledge Base.', 'Buka dokumen terkait, lepas lalu pasang kembali tanda rahasia (hapus potongan otomatis), atau hubungi pengembang.')
            : $this->add('OK', 'Tidak ada potongan teks dari dokumen rahasia di indeks AI');

        $mismatch = Document::query()->where('is_confidential', true)->where('index_status', '!=', Document::INDEX_DIKECUALIKAN)->count();
        $mismatch > 0
            ? $this->add('PERINGATAN', "{$mismatch} dokumen rahasia berstatus indeks selain \"dikecualikan\"", '', 'Simpan ulang dokumennya dari menu Dokumen agar statusnya konsisten.')
            : $this->add('OK', 'Status indeks dokumen rahasia konsisten');

        $stale = DocumentChunk::query()
            ->join('documents', 'documents.document_id', '=', 'document_chunks.document_id')
            ->whereNotNull('documents.deleted_at')
            ->count();
        if ($stale > 0) {
            $this->add('INFO', "{$stale} potongan teks milik dokumen yang sudah dihapus", 'Tidak ikut dicari, tetapi menyimpan isi dokumen yang sudah dihapus.', 'Bersihkan dengan perintah tinker di dokumentasi, atau abaikan.');
        }

        $test = [
            'akun' => User::query()->where('email', 'like', 'uji.%@kampus.test')->count(),
            'event' => Event::withTrashed()->where('name', 'like', 'Uji%')->count(),
            'dokumen' => Document::withTrashed()->where('title', 'like', 'Uji%')->count(),
            'sponsor' => Sponsor::query()->where('name', 'like', 'Uji%')->count(),
            'catatan log' => ActivityLog::query()->where('description', 'like', '%uji.%@kampus.test%')->count(),
        ];
        $leftover = array_filter($test);
        $leftover === []
            ? $this->add('OK', 'Tidak ada sisa data uji (awalan "Uji")')
            : $this->add('PERINGATAN', 'Ada sisa data uji', collect($leftover)->map(fn ($n, $k) => "{$k}: {$n}")->implode(', '), 'Hapus sebelum serah terima (Langkah 9.5).');

        $failed = DB::table('failed_jobs')->count();
        $failed > 0
            ? $this->add('PERINGATAN', "{$failed} tugas antrean gagal", '', 'Periksa dengan php artisan queue:failed.')
            : $this->add('OK', 'Tidak ada tugas antrean yang gagal');
    }

    // ---------------------------------------------------------------- laporan

    private function report(): int
    {
        $colors = ['KRITIS' => 'red', 'PERINGATAN' => 'yellow', 'INFO' => 'cyan', 'OK' => 'green'];
        $order = array_keys($colors);
        usort($this->rows, fn ($a, $b) => array_search($a[0], $order) <=> array_search($b[0], $order));

        $count = array_fill_keys($order, 0);
        foreach ($this->rows as [$level, $title, $detail, $fix]) {
            $count[$level]++;
            $this->line(sprintf('<fg=%s;options=bold>[%s]</> %s', $colors[$level], $level, $title));
            if ($level !== 'OK') {
                if ($detail !== '') {
                    $this->line("         {$detail}");
                }
                if ($fix !== '') {
                    $this->line("         Saran: {$fix}");
                }
            }
        }

        $this->newLine();
        $this->line(sprintf('Ringkasan: %d kritis, %d peringatan, %d informasi, %d lolos.', $count['KRITIS'], $count['PERINGATAN'], $count['INFO'], $count['OK']));

        return $count['KRITIS'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}