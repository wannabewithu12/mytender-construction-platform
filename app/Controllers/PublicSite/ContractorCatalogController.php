<?php

declare(strict_types=1);

namespace App\Controllers\PublicSite;

use Core\Request;

final class ContractorCatalogController
{
    public function index(Request $request): string
    {
        $db = db();
        $q = trim((string) $request->query('q', ''));
        $specId = (string) $request->query('specialization_id', '');
        $provId = (string) $request->query('province_id', '');
        $minRating = (float) $request->query('min_rating', 0);

        $where = ["cp.verification_status = 'verified'", 'cp.deleted_at IS NULL', 'u.is_active = 1', 'u.banned_at IS NULL', 'u.deleted_at IS NULL'];
        $params = [];

        if ($q !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
            $where[] = '(cp.company_name LIKE ? OR cp.description LIKE ? OR r.name LIKE ?)';
            $like = "%{$escaped}%";
            array_push($params, $like, $like, $like);
        }
        if ($provId !== '') {
            $where[] = 'cp.province_id = ?';
            $params[] = $provId;
        }
        if ($minRating > 0) {
            $where[] = 'cp.rating_avg >= ?';
            $params[] = $minRating;
        }
        if ($specId !== '') {
            $where[] = 'EXISTS (SELECT 1 FROM contractor_specializations cs WHERE cs.contractor_profile_id = cp.id AND cs.specialization_id = ?)';
            $params[] = (int) $specId;
        }

        $contractors = $db->fetchAll(
            "SELECT cp.*, r.name AS regency_name, pr.name AS province_name,
                    (SELECT COUNT(*) FROM portfolios pf WHERE pf.contractor_profile_id = cp.id) AS portfolio_count,
                    (SELECT COUNT(*) FROM service_catalogs sc WHERE sc.contractor_profile_id = cp.id AND sc.is_active = 1 AND sc.deleted_at IS NULL) AS service_count
             FROM contractor_profiles cp
             JOIN users u ON u.id = cp.user_id
             LEFT JOIN regencies r ON r.id = cp.regency_id
             LEFT JOIN provinces pr ON pr.id = cp.province_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY cp.rating_avg DESC, cp.completed_projects_count DESC, cp.id DESC LIMIT 36",
            $params
        );

        $specializations = $db->fetchAll('SELECT * FROM specializations WHERE is_active = 1 ORDER BY name ASC');
        $provinces = $db->fetchAll('SELECT * FROM provinces ORDER BY name ASC');

        return view('public.contractors.index', compact('contractors', 'specializations', 'provinces', 'q', 'specId', 'provId', 'minRating'));
    }

    public function show(Request $request, string $slug): string
    {
        $db = db();
        $contractor = $db->fetch(
            "SELECT cp.*, u.name AS owner_name, r.name AS regency_name, pr.name AS province_name
             FROM contractor_profiles cp
             JOIN users u ON u.id = cp.user_id
             LEFT JOIN regencies r ON r.id = cp.regency_id
             LEFT JOIN provinces pr ON pr.id = cp.province_id
             WHERE cp.slug = ? AND cp.verification_status = 'verified' AND cp.deleted_at IS NULL AND u.is_active = 1 AND u.banned_at IS NULL AND u.deleted_at IS NULL LIMIT 1",
            [$slug]
        );
        if (!$contractor) {
            abort_http(404, 'Profil kontraktor tidak ditemukan atau belum terverifikasi.');
        }

        $cid = (int) $contractor['id'];
        $specs = $db->fetchAll(
            'SELECT s.name, cs.years_experience FROM contractor_specializations cs JOIN specializations s ON s.id = cs.specialization_id WHERE cs.contractor_profile_id = ?',
            [$cid]
        );
        $areas = $db->fetchAll(
            'SELECT r.name FROM contractor_service_areas csa JOIN regencies r ON r.id = csa.regency_id WHERE csa.contractor_profile_id = ?',
            [$cid]
        );
        $portfolios = $db->fetchAll(
            'SELECT p.*, s.name AS specialization_name FROM portfolios p LEFT JOIN specializations s ON s.id = p.specialization_id WHERE p.contractor_profile_id = ? ORDER BY p.year DESC, p.id DESC',
            [$cid]
        );
        $services = $db->fetchAll(
            'SELECT sc.*, s.name AS specialization_name FROM service_catalogs sc LEFT JOIN specializations s ON s.id = sc.specialization_id WHERE sc.contractor_profile_id = ? AND sc.is_active = 1 AND sc.deleted_at IS NULL ORDER BY sc.id DESC',
            [$cid]
        );
        $reviews = $db->fetchAll(
            'SELECT rv.*, u.name AS client_name, prj.title AS project_title FROM reviews rv JOIN users u ON u.id = rv.client_id JOIN contracts c ON c.id = rv.contract_id JOIN projects prj ON prj.id = c.project_id WHERE rv.contractor_profile_id = ? ORDER BY rv.id DESC LIMIT 20',
            [$cid]
        );
        $approvedDocs = $db->fetchAll(
            "SELECT type, document_number, expires_at FROM contractor_documents WHERE contractor_profile_id = ? AND status = 'approved'",
            [$cid]
        );

        return view('public.contractors.show', compact('contractor', 'specs', 'areas', 'portfolios', 'services', 'reviews', 'approvedDocs'));
    }
}
