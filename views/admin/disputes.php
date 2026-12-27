<?php
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Mediasi Sengketa');
View::startSection('page-title', 'Pusat Mediasi & Resolusi Sengketa');
View::startSection('page-subtitle', 'Tinjau bukti tiga pihak dan tetapkan putusan distribusi saldo Escrow');
View::startSection('content');
?>
<?php if (empty($disputes)): ?>
    <div class="card"><div class="card-empty">Tidak ada tiket sengketa proyek saat ini.</div></div>
<?php else: ?>
    <div class="stack">
        <?php foreach ($disputes as $d): ?>
            <?php $isClosed = in_array((string) $d['status'], ['resolved', 'closed'], true); ?>
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3 style="margin:0;"><span class="mono"><?= e($d['ticket_number']) ?></span> — <?= e($d['subject']) ?></h3>
                        <p class="small muted" style="margin:.15rem 0 0;">
                            Proyek: <a href="<?= e(route('projects.room', [$d['project_code'], 'tab' => 'komunikasi'])) ?>"><?= e($d['project_title']) ?></a>
                            &middot; Dibuka oleh <?= e($d['raised_by_name']) ?> &middot; Kontraktor: <?= e($d['company_name']) ?>
                            &middot; Saldo Escrow Tertahan: <strong><?= e(rupiah($d['escrow_balance'])) ?></strong>
                        </p>
                    </div>
                    <?= status_badge((string) $d['status'], 'dispute') ?>
                </div>
                <div class="card-body grid-2" style="gap:1.25rem;align-items:start;">
                    <div>
                        <div style="padding:.85rem;border-radius:10px;background:var(--surface-2);border:1px solid var(--border);margin-bottom:.85rem;">
                            <div class="small muted" style="margin-bottom:.25rem;">Uraian Sengketa (<?= e($d['category']) ?>)</div>
                            <div><?= nl2br(e($d['description'])) ?></div>
                        </div>

                        <h4 style="margin:0 0 .5rem;font-size:.9rem;">Percakapan Mediasi (<?= count($d['messages']) ?>)</h4>
                        <div class="chat-box" style="padding:0;max-height:280px;margin-bottom:.75rem;">
                            <?php if (empty($d['messages'])): ?>
                                <div class="small muted">Belum ada pesan mediasi.</div>
                            <?php else: ?>
                                <?php foreach ($d['messages'] as $msg): ?>
                                    <div class="chat-msg<?= ($msg['sender_role'] ?? '') === 'admin' ? ' mine' : '' ?>" style="max-width:92%;<?= !empty($msg['is_internal_note']) ? 'background:var(--amber-soft);color:var(--text);border:1px dashed var(--amber);' : '' ?>">
                                        <div class="chat-meta">
                                            <strong><?= e($msg['sender_name']) ?> (<?= e(strtoupper((string) $msg['sender_role'])) ?>)<?= !empty($msg['is_internal_note']) ? ' [CATATAN INTERNAL]' : '' ?></strong>
                                            <span><?= e(tgl($msg['created_at'], true)) ?></span>
                                        </div>
                                        <div class="small"><?= nl2br(e($msg['message'])) ?></div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <?php if (!$isClosed): ?>
                            <form method="POST" action="<?= e(route('admin.disputes.reply', $d['id'])) ?>" class="form-stack">
                                <?= csrf_field() ?>
                                <textarea name="body" class="textarea" rows="2" required placeholder="Tulis pesan mediasi atau catatan internal Admin..."></textarea>
                                <div style="display:flex;justify-content:space-between;align-items:center;">
                                    <label class="small" style="display:inline-flex;align-items:center;gap:.35rem;cursor:pointer;">
                                        <input type="checkbox" name="is_internal_note" value="1"> Catatan Internal Admin saja
                                    </label>
                                    <button type="submit" class="btn btn-outline btn-sm">Kirim Pesan</button>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>

                    <div style="padding:1rem;border-radius:10px;border:1px solid var(--border);background:var(--surface-2);">
                        <?php if ($isClosed): ?>
                            <h4 style="margin:0 0 .5rem;">Putusan Resmi Admin</h4>
                            <div class="small"><strong>Resolusi:</strong> <?= e(strtoupper((string) $d['resolution'])) ?></div>
                            <?php if ($d['contractor_share_percent'] !== null): ?>
                                <div class="small"><strong>Porsi Kontraktor:</strong> <?= e((string) $d['contractor_share_percent']) ?>%</div>
                            <?php endif; ?>
                            <div class="small" style="margin-top:.4rem;"><?= nl2br(e($d['resolution_notes'] ?? '-')) ?></div>
                            <div class="small muted" style="margin-top:.5rem;">Diselesaikan: <?= e(tgl($d['resolved_at'], true)) ?></div>
                        <?php else: ?>
                            <form method="POST" action="<?= e(route('admin.disputes.resolve', $d['id'])) ?>" class="form-stack" onsubmit="return confirm('Tetapkan putusan final dan eksekusi distribusi Escrow?');">
                                <?= csrf_field() ?>
                                <h4 style="margin:0;">Tetapkan Putusan Mediasi</h4>
                                <div class="field">
                                    <label class="label">Keputusan Distribusi Escrow *</label>
                                    <select name="resolution" class="select js-dispute-resolution" data-target="share-wrap-<?= (int) $d['id'] ?>" required>
                                        <option value="release_to_contractor">Lepas 100% Saldo Escrow ke Kontraktor</option>
                                        <option value="refund_to_client">Kembalikan 100% Saldo Escrow ke Klien (Refund)</option>
                                        <option value="partial_split">Bagi Proporsional (Partial Split)</option>
                                        <option value="rework_required">Wajib Perbaikan Pekerjaan (Rework)</option>
                                        <option value="no_action">Tutup Tanpa Mutasi Dana</option>
                                    </select>
                                </div>
                                <div class="field" id="share-wrap-<?= (int) $d['id'] ?>" style="display:none;">
                                    <label class="label">Porsi Kontraktor (%) — Khusus Partial Split</label>
                                    <input type="number" name="contractor_share_percent" class="input" min="0" max="100" value="50" disabled>
                                </div>
                                <div class="field">
                                    <label class="label">Referensi Transfer (Opsional)</label>
                                    <input type="text" name="transfer_reference" class="input mono" maxlength="100" placeholder="No. bukti transfer / referensi bank">
                                </div>
                                <div class="field">
                                    <label class="label">Pertimbangan &amp; Putusan Resmi *</label>
                                    <textarea name="resolution_notes" class="textarea" rows="3" required minlength="5" placeholder="Jelaskan dasar keputusan mediasi berdasarkan bukti lapangan..."></textarea>
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm">Eksekusi Putusan Final</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php View::endSection(); ?>
<?php View::startPush('scripts'); ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.js-dispute-resolution').forEach(function (sel) {
        function sync() {
            var wrap = document.getElementById(sel.dataset.target);
            if (!wrap) return;
            var isSplit = sel.value === 'partial_split';
            wrap.style.display = isSplit ? '' : 'none';
            var inp = wrap.querySelector('input');
            if (inp) inp.disabled = !isSplit;
        }
        sel.addEventListener('change', sync);
        sync();
    });
});
</script>
<?php View::endPush(); ?>
