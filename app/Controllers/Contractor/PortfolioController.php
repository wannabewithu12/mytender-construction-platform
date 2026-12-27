<?php

declare(strict_types=1);

namespace App\Controllers\Contractor;

use Core\Auth;
use Core\Request;
use Core\Session;
use Core\Validator;

final class PortfolioController
{
    public function index(Request $request): string
    {
        $db = db();
        $profile = Auth::contractorProfile();
        if (!$profile) {
            abort_http(403);
        }
        $cid = (int) $profile['id'];

        $portfolios = $db->fetchAll(
            'SELECT p.*, (SELECT COUNT(*) FROM portfolio_images pi WHERE pi.portfolio_id = p.id) AS images_count
             FROM portfolios p WHERE p.contractor_profile_id = ? ORDER BY p.id DESC',
            [$cid]
        );
        $services = $db->fetchAll(
            'SELECT sc.*, s.name AS specialization_name FROM service_catalogs sc LEFT JOIN specializations s ON s.id = sc.specialization_id WHERE sc.contractor_profile_id = ? AND sc.deleted_at IS NULL ORDER BY sc.id DESC',
            [$cid]
        );
        $specializations = $db->fetchAll('SELECT * FROM specializations WHERE is_active = 1 ORDER BY name ASC');

        return view('kontraktor.portfolio', compact('profile', 'portfolios', 'services', 'specializations'));
    }

    public function storePortfolio(Request $request): never
    {
        $profile = Auth::contractorProfile();
        if (!$profile) {
            abort_http(403);
        }
        $cid = (int) $profile['id'];

        $v = new Validator($request->all(), [
            'title'             => 'required|string|min:3|max:150',
            'location'          => 'nullable|string|max:150',
            'year'              => 'nullable|integer|between:1990,2030',
            'specialization_id' => 'nullable|integer|exists:specializations,id',
            'project_value'     => 'nullable|numeric|min:0|max:999999999999',
            'description'       => 'nullable|string|max:2000',
        ]);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            Session::flashInput($request->all());
            back('error', $v->firstError());
        }

        $data = $v->validated();
        $photos = array_slice($request->multiFiles('photos'), 0, 5);
        // Validasi seluruh foto terlebih dahulu sebelum menyimpan satu pun ke disk
        foreach ($photos as $photo) {
            $err = Validator::validateFile($photo, ['jpg', 'jpeg', 'png', 'webp'], 5120, false);
            if ($err !== null) {
                Session::flashInput($request->all());
                back('error', $err);
            }
        }

        $coverPath = null;
        $savedPhotos = [];
        $absPaths = [];
        try {
            foreach ($photos as $idx => $photo) {
                $stored = store_uploaded_file($photo, "portfolios/{$cid}", true);
                $absPaths[] = $stored['abs_path'];
                if ($idx === 0) {
                    $coverPath = $stored['path'];
                }
                $savedPhotos[] = $stored['path'];
            }

            $now = now_str();
            db()->transaction(function () use ($cid, $data, $coverPath, $savedPhotos, $now): void {
                $pfId = db()->insert('portfolios', [
                    'contractor_profile_id' => $cid,
                    'specialization_id'     => $data['specialization_id'] ? (int) $data['specialization_id'] : null,
                    'title'                 => $data['title'],
                    'description'           => $data['description'] ?: null,
                    'location'              => $data['location'] ?: null,
                    'year'                  => $data['year'] ? (int) $data['year'] : (int) date('Y'),
                    'project_value'         => $data['project_value'] !== null && $data['project_value'] !== '' ? (float) $data['project_value'] : null,
                    'cover_path'            => $coverPath,
                    'created_at'            => $now,
                    'updated_at'            => $now,
                ]);

                foreach ($savedPhotos as $sort => $path) {
                    db()->insert('portfolio_images', [
                        'portfolio_id' => $pfId,
                        'path'         => $path,
                        'sort_order'   => $sort,
                        'created_at'   => $now,
                        'updated_at'   => $now,
                    ]);
                }
            });
        } catch (\Throwable $e) {
            foreach ($absPaths as $ap) {
                @unlink($ap);
            }
            log_app('warning', 'Gagal menyimpan portofolio: ' . $e->getMessage());
            Session::flashInput($request->all());
            back('error', 'Gagal menyimpan portofolio proyek. Silakan coba lagi.');
        }

        redirect(route('kontraktor.portfolio.index'), 'success', 'Portofolio proyek berhasil ditambahkan.');
    }

    public function destroyPortfolio(Request $request, string $id): never
    {
        $profile = Auth::contractorProfile();
        if (!$profile) {
            abort_http(403);
        }
        $db = db();
        $pf = $db->fetch('SELECT id, cover_path FROM portfolios WHERE id = ? AND contractor_profile_id = ? LIMIT 1', [(int) $id, (int) $profile['id']]);
        if (!$pf) {
            abort_http(404);
        }
        $imgs = $db->fetchAll('SELECT path FROM portfolio_images WHERE portfolio_id = ?', [(int) $pf['id']]);
        $db->delete('portfolios', 'id = ? AND contractor_profile_id = ?', [(int) $pf['id'], (int) $profile['id']]);

        // Bersihkan file fisik portofolio dari storage/app/public agar tidak tertinggal di disk
        $pubRoot = realpath(BASE_PATH . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'public');
        if ($pubRoot !== false) {
            $relPaths = [];
            if (!empty($pf['cover_path'])) {
                $relPaths[] = (string) $pf['cover_path'];
            }
            foreach ($imgs as $im) {
                if (!empty($im['path'])) {
                    $relPaths[] = (string) $im['path'];
                }
            }
            foreach (array_unique($relPaths) as $rel) {
                $cleanRel = str_replace(['..', "\0", '\\'], ['', '', '/'], ltrim($rel, '/'));
                $abs = realpath($pubRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanRel));
                if ($abs !== false && str_starts_with($abs, $pubRoot . DIRECTORY_SEPARATOR) && is_file($abs)) {
                    @unlink($abs);
                }
            }
        }
        redirect(route('kontraktor.portfolio.index'), 'success', 'Portofolio berhasil dihapus.');
    }

    public function storeService(Request $request): never
    {
        $profile = Auth::contractorProfile();
        if (!$profile) {
            abort_http(403);
        }
        $v = new Validator($request->all(), [
            'name'                    => 'required|string|min:3|max:150',
            'specialization_id'       => 'nullable|integer|exists:specializations,id',
            'unit'                    => 'required|in:m2,m3,unit,titik,paket',
            'estimated_duration_days' => 'nullable|integer|min:1|max:1095',
            'price_min'               => 'required|numeric|min:0|max:999999999999',
            'price_max'               => 'required|numeric|min:0|max:999999999999',
            'description'             => 'nullable|string|max:1500',
        ]);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            Session::flashInput($request->all());
            back('error', $v->firstError());
        }
        $data = $v->validated();
        if ((float) $data['price_max'] < (float) $data['price_min']) {
            back('error', 'Harga maksimum harus lebih besar atau sama dengan harga minimum.');
        }

        $now = now_str();
        db()->insert('service_catalogs', [
            'contractor_profile_id'   => (int) $profile['id'],
            'specialization_id'       => !empty($data['specialization_id']) ? (int) $data['specialization_id'] : null,
            'name'                    => $data['name'],
            'description'             => $data['description'] ?: null,
            'unit'                    => $data['unit'],
            'price_min'               => (float) $data['price_min'],
            'price_max'               => (float) $data['price_max'],
            'estimated_duration_days' => $data['estimated_duration_days'] ? (int) $data['estimated_duration_days'] : 60,
            'is_active'               => 1,
            'created_at'              => $now,
            'updated_at'              => $now,
        ]);

        redirect(route('kontraktor.portfolio.index'), 'success', 'Layanan katalog jasa berhasil ditambahkan.');
    }

    public function destroyService(Request $request, string $id): never
    {
        $profile = Auth::contractorProfile();
        if (!$profile) {
            abort_http(403);
        }
        // Verifikasi kepemilikan layanan terlebih dahulu agar tidak membocorkan oracle eksistensi booking milik kontraktor lain
        $service = db()->fetch(
            'SELECT id FROM service_catalogs WHERE id = ? AND contractor_profile_id = ? AND deleted_at IS NULL LIMIT 1',
            [(int) $id, (int) $profile['id']]
        );
        if (!$service) {
            abort_http(404);
        }
        $inUse = (int) db()->fetchValue(
            "SELECT COUNT(*) FROM bookings WHERE service_catalog_id = ? AND status NOT IN ('cancelled','declined','expired')",
            [(int) $service['id']],
            0
        );
        if ($inUse > 0) {
            back('error', 'Layanan jasa masih terikat pada Direct Booking aktif.');
        }
        db()->delete('service_catalogs', 'id = ? AND contractor_profile_id = ?', [(int) $service['id'], (int) $profile['id']]);
        redirect(route('kontraktor.portfolio.index'), 'success', 'Layanan jasa berhasil dihapus.');
    }
}
