<?php

declare(strict_types=1);

namespace App\Controllers\PublicSite;

use App\Services\NotificationService;
use Core\Auth;
use Core\Request;
use Core\Session;
use Core\Validator;

final class TenderCatalogController
{
    public function index(Request $request): string
    {
        $db = db();
        $q = trim((string) $request->query('q', ''));
        $specId = (string) $request->query('specialization_id', '');
        $provId = (string) $request->query('province_id', '');
        $status = (string) $request->query('status', '');

        $where = ["p.deleted_at IS NULL"];
        $params = [];

        if ($status !== '' && in_array($status, ['published', 'evaluation', 'awarded'], true)) {
            $where[] = 't.status = ?';
            $params[] = $status;
        } else {
            $where[] = "t.status IN ('published', 'evaluation')";
        }

        if ($q !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
            $where[] = '(p.title LIKE ? OR p.description LIKE ? OR t.tender_number LIKE ? OR r.name LIKE ?)';
            $like = "%{$escaped}%";
            array_push($params, $like, $like, $like, $like);
        }
        if ($specId !== '') {
            $where[] = 'p.specialization_id = ?';
            $params[] = (int) $specId;
        }
        if ($provId !== '') {
            $where[] = 'p.province_id = ?';
            $params[] = $provId;
        }

        $whereSql = implode(' AND ', $where);
        $tenders = $db->fetchAll(
            "SELECT t.*, p.title, p.code, p.budget_ceiling, p.expected_duration_days, p.building_type,
                    p.latitude, p.longitude, p.address, p.description,
                    s.name AS specialization_name, r.name AS regency_name, pr.name AS province_name,
                    u.name AS client_name,
                    (SELECT COUNT(*) FROM bids b WHERE b.tender_id = t.id AND b.status != 'withdrawn') AS bids_total
             FROM tenders t
             JOIN projects p ON p.id = t.project_id
             JOIN users u ON u.id = p.client_id
             LEFT JOIN specializations s ON s.id = p.specialization_id
             LEFT JOIN regencies r ON r.id = p.regency_id
             LEFT JOIN provinces pr ON pr.id = p.province_id
             WHERE {$whereSql}
             ORDER BY t.bid_deadline ASC, t.id DESC LIMIT 40",
            $params
        );

        $specializations = $db->fetchAll('SELECT * FROM specializations WHERE is_active = 1 ORDER BY name ASC');
        $provinces = $db->fetchAll('SELECT * FROM provinces ORDER BY name ASC');

        return view('public.tenders.index', compact('tenders', 'specializations', 'provinces', 'q', 'specId', 'provId', 'status'));
    }

    public function show(Request $request, string $id): string
    {
        $db = db();
        $tender = $db->fetch(
            "SELECT t.*, p.title, p.code, p.client_id, p.budget_ceiling, p.expected_duration_days,
                    p.expected_start_date, p.building_type, p.work_type, p.land_area_m2, p.building_area_m2,
                    p.floors, p.material_class, p.latitude, p.longitude, p.address, p.description,
                    s.name AS specialization_name, r.name AS regency_name, pr.name AS province_name,
                    u.name AS client_name
             FROM tenders t
             JOIN projects p ON p.id = t.project_id
             JOIN users u ON u.id = p.client_id
             LEFT JOIN specializations s ON s.id = p.specialization_id
             LEFT JOIN regencies r ON r.id = p.regency_id
             LEFT JOIN provinces pr ON pr.id = p.province_id
             WHERE t.id = ? AND p.deleted_at IS NULL LIMIT 1",
            [(int) $id]
        );
        if (!$tender) {
            abort_http(404, 'Tender tidak ditemukan.');
        }

        $user = Auth::user();
        $isOwner = $user && (int) $user['id'] === (int) $tender['client_id'];
        $isAdmin = $user && $user['role'] === 'admin';
        if (!in_array((string) $tender['status'], ['published', 'evaluation', 'awarded'], true) && !$isOwner && !$isAdmin) {
            abort_http(404, 'Tender tidak tersedia untuk publik.');
        }

        $questions = $db->fetchAll(
            "SELECT tq.*, u.name AS asker_name, ua.name AS answerer_name
             FROM tender_questions tq
             JOIN users u ON u.id = tq.asked_by
             LEFT JOIN users ua ON ua.id = tq.answered_by
             WHERE tq.tender_id = ? AND tq.is_published = 1
             ORDER BY tq.id ASC",
            [(int) $tender['id']]
        );

        $bidsCount = (int) $db->fetchValue("SELECT COUNT(*) FROM bids WHERE tender_id = ? AND status != 'withdrawn'", [(int) $tender['id']], 0);

        $contractorProfile = Auth::contractorProfile();
        $myBid = null;
        if ($contractorProfile) {
            $myBid = $db->fetch(
                'SELECT * FROM bids WHERE tender_id = ? AND contractor_profile_id = ? LIMIT 1',
                [(int) $tender['id'], (int) $contractorProfile['id']]
            );
        }

        $isOpen = $tender['status'] === 'published' && strtotime((string) $tender['bid_deadline']) > time();
        $isAanwijzingOpen = $isOpen
            && (empty($tender['aanwijzing_deadline']) || strtotime((string) $tender['aanwijzing_deadline']) > time());

        return view('public.tenders.show', compact(
            'tender', 'questions', 'bidsCount', 'isOwner', 'isAdmin', 'contractorProfile', 'myBid', 'isOpen', 'isAanwijzingOpen'
        ));
    }

    public function askQuestion(Request $request, string $id): never
    {
        $db = db();
        $tender = $db->fetch(
            'SELECT t.*, p.client_id, p.title FROM tenders t JOIN projects p ON p.id = t.project_id WHERE t.id = ? AND p.deleted_at IS NULL LIMIT 1',
            [(int) $id]
        );
        if (!$tender || (string) $tender['status'] !== 'published') {
            back('error', 'Forum Aanwijzing tidak tersedia untuk tender ini.');
        }
        if (!empty($tender['aanwijzing_deadline']) && strtotime((string) $tender['aanwijzing_deadline']) < time()) {
            back('error', 'Masa tanya-jawab (Aanwijzing) untuk tender ini telah berakhir.');
        }
        if (!empty($tender['bid_deadline']) && strtotime((string) $tender['bid_deadline']) < time()) {
            back('error', 'Batas waktu tender ini telah berakhir.');
        }

        $v = new Validator($request->all(), ['question' => 'required|string|min:5|max:1500']);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            Session::flashInput($request->all());
            back('error', $v->firstError());
        }

        $now = now_str();
        $questionText = $v->validated()['question'];
        $db->transaction(function () use ($db, $tender, $questionText, $now): void {
            $db->insert('tender_questions', [
                'tender_id'    => (int) $tender['id'],
                'asked_by'     => (int) Auth::id(),
                'question'     => $questionText,
                'is_published' => 1,
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);
            $db->query(
                'UPDATE tenders SET questions_count = questions_count + 1, updated_at = ? WHERE id = ?',
                [$now, (int) $tender['id']]
            );
        });

        (new NotificationService())->notifyUserById(
            (int) $tender['client_id'],
            'tender.question',
            'Pertanyaan Aanwijzing Baru',
            "Ada pertanyaan teknis baru pada tender {$tender['title']}.",
            'App\\Models\\Tender',
            (int) $tender['id']
        );

        redirect(route('public.tenders.show', $tender['id']) . '#aanwijzing', 'success', 'Pertanyaan Aanwijzing berhasil dikirim.');
    }

    public function answerQuestion(Request $request, string $tenderId, string $questionId): never
    {
        $db = db();
        $tender = $db->fetch(
            'SELECT t.*, p.client_id, p.title FROM tenders t JOIN projects p ON p.id = t.project_id WHERE t.id = ? AND p.deleted_at IS NULL LIMIT 1',
            [(int) $tenderId]
        );
        if (!$tender || !in_array((string) $tender['status'], ['published', 'evaluation'], true)) {
            abort_http(404);
        }
        $uid = (int) Auth::id();
        if ($uid !== (int) $tender['client_id'] && !Auth::isAdmin()) {
            abort_http(403, 'Hanya Pemilik Proyek yang dapat menjawab Aanwijzing.');
        }

        $question = $db->fetch(
            'SELECT id, asked_by FROM tender_questions WHERE id = ? AND tender_id = ? LIMIT 1',
            [(int) $questionId, (int) $tenderId]
        );
        if (!$question) {
            abort_http(404, 'Pertanyaan Aanwijzing tidak ditemukan.');
        }

        $v = new Validator($request->all(), ['answer' => 'required|string|min:3|max:2000']);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            back('error', $v->firstError());
        }

        $now = now_str();
        $db->update('tender_questions', [
            'answer'      => $v->validated()['answer'],
            'answered_by' => $uid,
            'answered_at' => $now,
            'updated_at'  => $now,
        ], 'id = ? AND tender_id = ?', [(int) $questionId, (int) $tenderId]);

        if ((int) $question['asked_by'] !== $uid) {
            (new NotificationService())->notifyUserById(
                (int) $question['asked_by'],
                'tender.question_answered',
                'Pertanyaan Aanwijzing Dijawab',
                "Pertanyaan teknis Anda pada tender {$tender['title']} telah dijawab oleh Pemilik Proyek.",
                'App\\Models\\Tender',
                (int) $tender['id']
            );
        }

        redirect(route('public.tenders.show', $tenderId) . '#aanwijzing', 'success', 'Jawaban Aanwijzing berhasil dipublikasikan.');
    }
}
