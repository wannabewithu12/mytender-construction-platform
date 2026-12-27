/* MyTender Instant Client-Side i18n Engine (<1ms DOM swap + background server sync) */
(function () {
  'use strict';

  var SUPPORTED = ['id', 'en', 'ja', 'zh'];
  var SKIP_TAGS = { SCRIPT: 1, STYLE: 1, TEXTAREA: 1, CODE: 1, PRE: 1, NOSCRIPT: 1, SVG: 1 };
  var ATTRS = ['placeholder', 'title', 'aria-label', 'data-confirm'];
  var MONTHS_ID = { Jan: 1, Feb: 2, Mar: 3, Apr: 4, Mei: 5, Jun: 6, Jul: 7, Agu: 8, Sep: 9, Okt: 10, Nov: 11, Des: 12 };
  var MONTHS_EN = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  var CODE_RE = /^(?:PRJ|SPK|INV|TND|BID|DSB|ESC|BKG|BAST|ADD|DSP|TRF|MYT)[-\/][A-Z0-9\/-]+$/i;
  var SKIP_RE = /^(?:https?:\/\/|mailto:|[\d\s.,:%+\-–—/→←·()•Rp$€¥]+$|[^\s@]+@[^\s@]+\.[^\s@]+$)/;

  var rawDicts = window.__MT_I18N_DICTS || { en: {}, ja: {}, zh: {} };
  var maps = { en: new Map(), ja: new Map(), zh: new Map() };
  var lowerMaps = { en: new Map(), ja: new Map(), zh: new Map() };
  var reverseMap = new Map(); // non-ID string -> canonical ID string
  var reverseLowerMap = new Map();
  var memo = { id: new Map(), en: new Map(), ja: new Map(), zh: new Map() };

  // Build O(1) lookup and reverse maps once at load (~2ms)
  (function initMaps() {
    var locales = ['en', 'ja', 'zh'];
    for (var l = 0; l < locales.length; l++) {
      var loc = locales[l];
      var obj = rawDicts[loc] || {};
      var keys = Object.keys(obj);
      for (var i = 0; i < keys.length; i++) {
        var idKey = keys[i];
        var val = obj[idKey];
        if (!val) continue;
        maps[loc].set(idKey, val);
        var idLow = idKey.toLowerCase();
        if (!lowerMaps[loc].has(idLow)) lowerMaps[loc].set(idLow, val);
        if (!reverseMap.has(val)) reverseMap.set(val, idKey);
        var valLow = val.toLowerCase();
        if (!reverseLowerMap.has(valLow)) reverseLowerMap.set(valLow, idKey);
      }
    }
  })();

  var currentLocale = (document.documentElement.getAttribute('lang') || 'id').toLowerCase();
  if (SUPPORTED.indexOf(currentLocale) === -1) currentLocale = 'id';

  var textOrigMap = new WeakMap();
  var attrOrigMap = new WeakMap();
  var titleOrig = null;
  var isApplying = false;

  function norm(s) {
    return String(s == null ? '' : s).replace(/\s+/g, ' ').trim();
  }

  function isProtected(s) {
    if (!s || s.length < 2) return true;
    if (s === 'MyTender') return true;
    if (CODE_RE.test(s) || SKIP_RE.test(s)) return true;
    return false;
  }

  function stripDecor(s) {
    var pre = '';
    var suf = '';
    var core = s;
    var mPre = core.match(/^([+↑↓←→•·\s]+)(.+)$/);
    if (mPre && mPre[1].trim() !== '') {
      pre = mPre[1];
      core = mPre[2].trim();
    }
    var mSuf = core.match(/^(.+?)(\s*(?:→|←|\*|:|\.\.\.))$/);
    if (mSuf && mSuf[1].trim() !== '') {
      suf = mSuf[2];
      core = mSuf[1].trim();
    }
    return { pre: pre, core: core, suf: suf };
  }

  function lookupExact(core, loc) {
    var exact = maps[loc].get(core);
    if (exact !== undefined) return exact;
    var low = lowerMaps[loc].get(core.toLowerCase());
    if (low !== undefined) return low;
    return null;
  }

  // Convert any server-rendered non-ID string back to canonical ID text (handles exact, decor, ·, label:value & dynamic patterns)
  function reverseCore(clean) {
    if (!clean || isProtected(clean)) return clean;

    var rev = reverseMap.get(clean) || reverseLowerMap.get(clean.toLowerCase());
    if (rev) return rev;

    var dec = stripDecor(clean);
    if (dec.pre || dec.suf) {
      var revDec = reverseMap.get(dec.core) || reverseLowerMap.get(dec.core.toLowerCase());
      if (revDec) return dec.pre + revDec + dec.suf;
      if (dec.pre && dec.core !== clean) {
        var rRec = reverseCore(dec.core);
        if (rRec !== dec.core) return dec.pre + rRec + dec.suf;
      }
    }

    // Composite middle-dot: "基準単価：Rp 5.800.000/m² · 階数係数：1×"
    if (clean.indexOf(' · ') !== -1) {
      var parts = clean.split(' · ');
      var changed = false;
      var out = [];
      for (var p = 0; p < parts.length; p++) {
        var rp = reverseCore(parts[p].trim());
        if (rp !== parts[p].trim()) changed = true;
        out.push(rp);
      }
      if (changed) return out.join(' · ');
    }

    var m;
    // Label: Value or Label：Value (ASCII or CJK fullwidth colon)
    if ((m = clean.match(/^([^:：]{1,45})[:：]\s*(.+)$/))) {
      var kRaw = m[1].trim();
      var vRaw = m[2].trim();
      var kRev = reverseMap.get(kRaw) || reverseMap.get(kRaw + ':') || reverseMap.get(kRaw + '：')
        || reverseLowerMap.get(kRaw.toLowerCase()) || reverseLowerMap.get(kRaw.toLowerCase() + ':');
      if (kRev) {
        kRev = kRev.replace(/[:：]\s*$/, '');
        return kRev + ': ' + reverseCore(vRaw);
      }
    }

    // Title with em-dash
    if ((m = clean.match(/^(.+?)\s+—\s+(.+)$/))) {
      var lRev = reverseCore(m[1].trim());
      var rRev = m[2].trim() === 'MyTender' ? 'MyTender' : reverseCore(m[2].trim());
      if (lRev !== m[1].trim() || rRev !== m[2].trim()) return lRev + ' — ' + rRev;
    }

    // Numbered tabs or Label (N)
    if ((m = clean.match(/^(\d+\.\s+)(.+?)(?:\s*\((\d+)\))?$/))) {
      var tRev = reverseMap.get(m[2].trim()) || reverseLowerMap.get(m[2].trim().toLowerCase());
      if (tRev) return m[1] + tRev + (m[3] !== undefined ? ' (' + m[3] + ')' : '');
    }
    if ((m = clean.match(/^(.+?)\s*\((\d+)\)$/))) {
      var lRev2 = reverseMap.get(m[1].trim()) || reverseLowerMap.get(m[1].trim().toLowerCase());
      if (lRev2) return lRev2 + ' (' + m[2] + ')';
    }

    // Reverse dynamic patterns from EN / JA / ZH -> canonical ID
    var revPatterns = [
      [/^Total Estimated Budget \(incl\.\s*([\d.,]+%)\s*contingency\)$/i, 'Estimasi Total Anggaran (termasuk kontingensi $1)'],
      [/^総見積予算（予備費\s*([\d.,]+%)\s*含む）$/, 'Estimasi Total Anggaran (termasuk kontingensi $1)'],
      [/^预算总估算（含\s*([\d.,]+%)\s*不可预见费）$/, 'Estimasi Total Anggaran (termasuk kontingensi $1)'],
      [/^(\d+)\s+active tenders$/i, '$1 tender aktif'],
      [/^進行中入札\s*(\d+)件$/, '$1 tender aktif'],
      [/^(\d+)\s*个活跃招标$/, '$1 tender aktif'],
      [/^(\d+)\s+unpaid invoices$/i, '$1 invoice belum lunas'],
      [/^未払い請求書\s*(\d+)件$/, '$1 invoice belum lunas'],
      [/^(\d+)\s*张未付发票$/, '$1 invoice belum lunas'],
      [/^(\d+)\s+BOQ bids$/i, '$1 penawaran RAB'],
      [/^見積入札\s*(\d+)件$/, '$1 penawaran RAB'],
      [/^(\d+)\s*份预算报价$/, '$1 penawaran RAB'],
      [/^(\d+)\s+bids$/i, '$1 penawaran'],
      [/^入札\s*(\d+)件$/, '$1 penawaran'],
      [/^(\d+)\s*份报价$/, '$1 penawaran'],
      [/^(\d+)\s+completed projects$/i, '$1 proyek selesai'],
      [/^完了案件\s*(\d+)件$/, '$1 proyek selesai'],
      [/^已完成\s*(\d+)\s*个项目$/, '$1 proyek selesai'],
      [/^(\d+)\s+Tenders$/i, '$1 Tender'],
      [/^(\d+)件の入札$/, '$1 Tender'],
      [/^(\d+)\s*个招标$/, '$1 Tender'],
      [/^(\d+)件の契約$/, '$1 SPK'],
      [/^(\d+)\s*份合同$/, '$1 SPK'],
      [/^認証済\s*(\d+)社$/, '$1 Verified'],
      [/^(\d+)\s*家认证$/, '$1 Verified'],
      [/^(\d+)\s+awaiting verification$/i, '$1 tunggu verifikasi'],
      [/^審査待ち\s*(\d+)件$/, '$1 tunggu verifikasi'],
      [/^(\d+)\s*待审核$/, '$1 tunggu verifikasi'],
      [/^(\d+)\s+Vault files$/i, '$1 arsip Vault'],
      [/^Vault書類\s*(\d+)件$/, '$1 arsip Vault'],
      [/^(\d+)\s*份文件库归档$/, '$1 arsip Vault'],
      [/^Handover & ([\d.,]+%)\s+Retention$/i, 'BAST & Retensi $1'],
      [/^引渡し・([\d.,]+%)\s*保証留保$/, 'BAST & Retensi $1'],
      [/^竣工验收与\s*([\d.,]+%)\s*质保金$/, 'BAST & Retensi $1'],
      [/^Work handover is recorded in BAST with a (\d+)-day maintenance warranty period\.$/i, 'Serah terima pekerjaan tercatat di BAST disertai masa garansi pemeliharaan selama $1 hari.'],
      [/^引渡書（BAST）発行後、(\d+)日間の瑕疵保証期間を設けています。$/, 'Serah terima pekerjaan tercatat di BAST disertai masa garansi pemeliharaan selama $1 hari.'],
      [/^签署竣工验收单（BAST）并保留\s*(\d+)\s*天工程质量保证期。$/, 'Serah terima pekerjaan tercatat di BAST disertai masa garansi pemeliharaan selama $1 hari.'],
      [/^(\d+)\s+clients\s*·\s*(\d+)\s+contractors$/i, '$1 klien · $2 kontraktor'],
      [/^発注者\s*(\d+)名\s*·\s*施工業者\s*(\d+)社$/, '$1 klien · $2 kontraktor'],
      [/^(\d+)\s*位业主\s*·\s*(\d+)\s*家承包商$/, '$1 klien · $2 kontraktor'],
      [/^(\d+)\s+ready to disburse$/i, '$1 siap cair'],
      [/^出金可能\s*(\d+)件$/, '$1 siap cair'],
      [/^(\d+)\s*笔待放款$/, '$1 siap cair'],
      [/^Details\s*\((\d+)\s*Bids\)$/i, 'Detail ($1 Bid)'],
      [/^詳細\s*\((\d+)件\)$/, 'Detail ($1 Bid)'],
      [/^详情\s*\((\d+)\s*份报价\)$/, 'Detail ($1 Bid)'],
      [/^(\d+)\s+days$/i, '$1 hari'],
      [/^(\d+)日間$/, '$1 hari'],
      [/^(\d+)\s*天$/, '$1 hari'],
      [/^(\d+)\s+floors$/i, '$1 lantai'],
      [/^(\d+)階建て$/, '$1 lantai'],
      [/^(\d+)\s*层$/, '$1 lantai'],
      [/^Save\s+(.+)$/i, 'Hemat $1'],
      [/^(.+)\s+節約$/, 'Hemat $1'],
      [/^节省\s+(.+)$/, 'Hemat $1'],
      [/^Stage #(\d+)$/i, 'Tahap #$1'],
      [/^段階 #(\d+)$/, 'Tahap #$1'],
      [/^阶段 #(\d+)$/, 'Tahap #$1'],
      [/^Fee\s+([\d.,]+%)$/i, 'Fee $1'],
      [/^手数料\s+([\d.,]+%)$/, 'Fee $1'],
      [/^服务费\s+([\d.,]+%)$/, 'Fee $1'],
      [/^Retention\s+([\d.,]+%)$/i, 'Retensi $1'],
      [/^留保金\s+([\d.,]+%)$/, 'Retensi $1'],
      [/^质保金\s+([\d.,]+%)$/, 'Retensi $1'],
    ];
    for (var i = 0; i < revPatterns.length; i++) {
      if (revPatterns[i][0].test(clean)) {
        return clean.replace(revPatterns[i][0], revPatterns[i][1]);
      }
    }

    // Reverse EN/CJK dates back to ID date
    var ID_MONTHS = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    var EN_MONTH_NUM = { Jan: 1, Feb: 2, Mar: 3, Apr: 4, May: 5, Jun: 6, Jul: 7, Aug: 8, Sep: 9, Oct: 10, Nov: 11, Dec: 12 };
    if ((m = clean.match(/^(\d{1,2})\s+(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\s+(\d{4})(.*)$/))) {
      return m[1] + ' ' + ID_MONTHS[EN_MONTH_NUM[m[2]]] + ' ' + m[3] + m[4];
    }
    if ((m = clean.match(/^(\d{4})年(\d{1,2})月(\d{1,2})日(.*)$/))) {
      var dd = m[3].length === 1 ? '0' + m[3] : m[3];
      return dd + ' ' + (ID_MONTHS[parseInt(m[2], 10)] || 'Jan') + ' ' + m[1] + m[4];
    }

    return clean;
  }

  function toCanonicalId(str, fromLoc) {
    var clean = norm(str);
    if (!clean || fromLoc === 'id' || isProtected(clean)) return str;
    var lead = (str.match(/^\s*/) || [''])[0];
    var trail = (str.match(/\s*$/) || [''])[0];
    var rev = reverseCore(clean);
    return rev === clean ? str : (lead + rev + trail);
  }

  function translateCore(core, loc) {
    if (!core || isProtected(core)) return core;
    if (loc === 'id') return core;

    // 1. Direct dictionary match
    var hit = lookupExact(core, loc);
    if (hit !== null) return hit;

    // 2. Strip leading/trailing symbols (+ , ↑ , →, *, :)
    var dec = stripDecor(core);
    if (dec.pre || dec.suf) {
      var decHit = lookupExact(dec.core, loc);
      if (decHit !== null) return dec.pre + decHit + dec.suf;
      // Also recurse dynamic rules on core if prefix like "↑ " existed
      if (dec.pre && dec.core !== core) {
        var rec = translateCore(dec.core, loc);
        if (rec !== dec.core) return dec.pre + rec + dec.suf;
      }
    }

    var m;

    // 3. Numbered Project Room tabs: "1. Milestone & SPK", "2. Log Progres (2)"
    if ((m = core.match(/^(\d+\.\s+)(.+?)(?:\s*\((\d+)\))?$/))) {
      var tabHit = lookupExact(m[2].trim(), loc);
      if (tabHit !== null) return m[1] + tabHit + (m[3] !== undefined ? ' (' + m[3] + ')' : '');
    }

    // 4. Label with trailing count in parens: "Komparasi (3)", "Daftar Proyek Saya (4)"
    if ((m = core.match(/^(.+?)\s*\((\d+)\)$/))) {
      var lblHit = lookupExact(m[1].trim(), loc);
      if (lblHit !== null) return lblHit + ' (' + m[2] + ')';
    }

    // 5. Detail (N Bid)
    if ((m = core.match(/^Detail\s*\((\d+)\s*Bid\)$/i))) {
      if (loc === 'en') return 'Details (' + m[1] + ' Bids)';
      if (loc === 'ja') return '詳細 (' + m[1] + '件)';
      return '详情 (' + m[1] + ' 份报价)';
    }

    // 6. Middle-dot composite strings: "2 Lantai · Menengah", "Fee 2.5% · Retensi 5%"
    if (core.indexOf(' · ') !== -1) {
      var parts = core.split(' · ');
      var changed = false;
      var outParts = [];
      for (var p = 0; p < parts.length; p++) {
        var tp = translateCore(parts[p].trim(), loc);
        if (tp !== parts[p].trim()) changed = true;
        outParts.push(tp);
      }
      if (changed) return outParts.join(' · ');
    }

    // 7. Colon label: value strings: "Nomor Kontrak: SPK/...", "Awal: Rp 400 Jt", "Status: ACTIVE"
    if ((m = core.match(/^([^:]{2,45}):\s*(.+)$/))) {
      var kPart = m[1].trim();
      var vPart = m[2].trim();
      var kTr = lookupExact(kPart, loc) || lookupExact(kPart + ':', loc);
      if (kTr !== null) {
        kTr = kTr.replace(/[:：]\s*$/, '');
        var vTr = translateCore(vPart, loc);
        var sep = (loc === 'ja' || loc === 'zh') ? '：' : ': ';
        return kTr + sep + vTr;
      }
    }

    // 8. Title with em-dash: "Dashboard Klien — MyTender", "Ruang Proyek — ..."
    if ((m = core.match(/^(.+?)\s+—\s+(.+)$/))) {
      var leftTr = translateCore(m[1].trim(), loc);
      var rightTr = m[2].trim() === 'MyTender' ? 'MyTender' : translateCore(m[2].trim(), loc);
      if (leftTr !== m[1].trim() || rightTr !== m[2].trim()) return leftTr + ' — ' + rightTr;
    }

    // 9. Milestone name: "Termin 1 — Uang Muka (DP 30%)"
    if ((m = core.match(/^Termin\s+(\d+)\s*[—–-]\s*(.+)$/i))) {
      var rest = m[2];
      if (loc === 'en') {
        rest = rest.replace(/Uang Muka/gi, 'Down Payment')
          .replace(/Pondasi/gi, 'Foundation')
          .replace(/Struktur/gi, 'Structure')
          .replace(/Dinding/gi, 'Walls')
          .replace(/Atap/gi, 'Roofing')
          .replace(/Lantai\s*(\d+)/gi, 'Floor $1')
          .replace(/Progres/gi, 'Progress')
          .replace(/Persiapan/gi, 'Preparation')
          .replace(/Arsitektur/gi, 'Architecture')
          .replace(/Finishing/gi, 'Finishing')
          .replace(/Serah Terima/gi, 'Handover')
          .replace(/Pelunasan/gi, 'Final Payment');
        return 'Milestone ' + m[1] + ' — ' + rest;
      }
      if (loc === 'ja') {
        rest = rest.replace(/Uang Muka/gi, '前払金').replace(/Progres/gi, '進捗').replace(/Struktur/gi, '構造')
          .replace(/Serah Terima/gi, '引渡し').replace(/Pelunasan/gi, '残金決済').replace(/Finishing/gi, '仕上げ');
        return '出来高 ' + m[1] + ' — ' + rest;
      }
      rest = rest.replace(/Uang Muka/gi, '预付款').replace(/Progres/gi, '进度').replace(/Struktur/gi, '主体结构')
        .replace(/Serah Terima/gi, '竣工验收').replace(/Pelunasan/gi, '尾款结算').replace(/Finishing/gi, '装饰装修');
      return '阶段 ' + m[1] + ' — ' + rest;
    }

    // 10. Stage tag: "Tahap #1"
    if ((m = core.match(/^Tahap\s*#(\d+)$/i))) {
      if (loc === 'en') return 'Stage #' + m[1];
      if (loc === 'ja') return '段階 #' + m[1];
      return '阶段 #' + m[1];
    }

    // 11. Indonesian Dates: "24 Des 2026" or "24 Des 2026 15:30"
    if ((m = core.match(/^(\d{1,2})\s+(Jan|Feb|Mar|Apr|Mei|Jun|Jul|Agu|Sep|Okt|Nov|Des)\s+(\d{4})(.*)$/))) {
      var mNum = MONTHS_ID[m[2]];
      if (mNum) {
        if (loc === 'en') return m[1] + ' ' + MONTHS_EN[mNum] + ' ' + m[3] + m[4];
        return m[3] + '年' + mNum + '月' + parseInt(m[1], 10) + '日' + m[4];
      }
    }

    // 12. Countable & dynamic phrase patterns
    var patterns = [
      [/^(\d+)\s+tender aktif$/i, '$1 active tenders', '進行中入札 $1件', '$1 个活跃招标'],
      [/^(\d+)\s+invoice belum lunas$/i, '$1 unpaid invoices', '未払い請求書 $1件', '$1 张未付发票'],
      [/^(\d+)\s+penawaran(?:\s+masuk)?$/i, '$1 bids', '入札 $1件', '$1 份报价'],
      [/^(\d+)\s+penawaran RAB$/i, '$1 BOQ bids', '見積入札 $1件', '$1 份预算报价'],
      [/^(\d+)\s+proyek selesai$/i, '$1 completed projects', '完了案件 $1件', '已完成 $1 个项目'],
      [/^(\d+)\s+proyek$/i, '$1 projects', '$1件の案件', '$1 个项目'],
      [/^(\d+)\s+kontrak$/i, '$1 contracts', '$1件の契約', '$1 份合同'],
      [/^(\d+)\s+Tender$/i, '$1 Tenders', '$1件の入札', '$1 个招标'],
      [/^(\d+)\s+SPK$/i, '$1 SPK', '$1件の契約', '$1 份合同'],
      [/^(\d+)\s+Verified$/i, '$1 Verified', '認証済 $1社', '$1 家认证'],
      [/^(\d+)\s+tunggu verifikasi$/i, '$1 awaiting verification', '審査待ち $1件', '$1 待审核'],
      [/^(\d+)\s+arsip Vault$/i, '$1 Vault files', 'Vault書類 $1件', '$1 份文件库归档'],
      [/^(\d+)\s+dokumen(?: legal)?$/i, '$1 documents', '書類 $1件', '$1 份文件'],
      [/^(\d+)\s+portofolio$/i, '$1 portfolios', '施工実績 $1件', '$1 个案例'],
      [/^(\d+)\s+layanan$/i, '$1 services', 'サービス $1件', '$1 项服务'],
      [/^(\d+)\s+ulasan$/i, '$1 reviews', 'レビュー $1件', '$1 条评价'],
      [/^(\d+)\s+Pertanyaan$/i, '$1 Questions', '質問 $1件', '$1 个问题'],
      [/^(\d+)\s+foto$/i, '$1 photos', '写真 $1枚', '$1 张照片'],
      [/^(\d+)\s+hari(?:\s+kalender)?$/i, '$1 days', '$1日間', '$1 天'],
      [/^(\d+)\s+Hari$/i, '$1 Days', '$1日間', '$1 天'],
      [/^(\d+)\s+lantai$/i, '$1 floors', '$1階建て', '$1 层'],
      [/^(\d+)\s+Lantai$/i, '$1 Floors', '$1階建て', '$1 层'],
      [/^(\d+)\s+jam$/i, '$1 hours', '$1時間', '$1 小时'],
      [/^(\d+)\s+menit lalu$/i, '$1 min ago', '$1分前', '$1 分钟前'],
      [/^(\d+)\s+jam lalu$/i, '$1 hr ago', '$1時間前', '$1 小时前'],
      [/^(\d+)\s+hari lalu$/i, '$1 days ago', '$1日前', '$1 天前'],
      [/^(\d+)\s+detik$/i, '$1 seconds', '$1秒', '$1 秒'],
      [/^Hemat\s+(.+)$/i, 'Save $1', '$1 節約', '节省 $1'],
      [/^Di atas pagu\s+(.+)$/i, 'Above budget $1', '予算超過 $1', '超出预算 $1'],
      [/^Ditandatangani\s+(.+)$/i, 'Signed $1', '署名済 $1', '已签署 $1'],
      [/^Fee\s+([\d.,]+%)$/i, 'Fee $1', '手数料 $1', '服务费 $1'],
      [/^Retensi\s+([\d.,]+%)$/i, 'Retention $1', '留保金 $1', '质保金 $1'],
      [/^BAST & Retensi\s+([\d.,]+%)$/i, 'Handover & $1 Retention', '引渡し・$1 保証留保', '竣工验收与 $1 质保金'],
      [/^Serah terima pekerjaan tercatat di BAST disertai masa garansi pemeliharaan selama\s+(\d+)\s+hari\.$/i,
        'Work handover is recorded in BAST with a $1-day maintenance warranty period.',
        '引渡書（BAST）発行後、$1日間の瑕疵保証期間を設けています。',
        '签署竣工验收单（BAST）并保留 $1 天工程质量保证期。'],
      [/^Estimasi Total Anggaran \(termasuk kontingensi\s+([\d.,]+%)\)$/i,
        'Total Estimated Budget (incl. $1 contingency)',
        '総見積予算（予備費 $1 含む）',
        '预算总估算（含 $1 不可预见费）'],
      [/^(\d+)\s+klien\s*·\s*(\d+)\s+kontraktor$/i, '$1 clients · $2 contractors', '発注者 $1名 · 施工業者 $2社', '$1 位业主 · $2 家承包商'],
      [/^(\d+)\s+siap cair$/i, '$1 ready to disburse', '出金可能 $1件', '$1 笔待放款'],
    ];

    var locIdx = loc === 'en' ? 1 : (loc === 'ja' ? 2 : 3);
    for (var i = 0; i < patterns.length; i++) {
      if (patterns[i][0].test(core)) {
        return core.replace(patterns[i][0], patterns[i][locIdx]);
      }
    }

    // 13. Status uppercase codes like ACTIVE / PENDING_SIGNATURE
    var statusUpper = {
      ACTIVE: ['Active', '有効', '进行中'],
      PENDING_SIGNATURE: ['Awaiting Signature', '署名待ち', '待签署'],
      HANDOVER: ['Handover', '引渡し', '验收中'],
      RETENTION: ['Retention', '瑕疵保証期間', '质保期'],
      COMPLETED: ['Completed', '完了', '已完成'],
      SUSPENDED: ['Suspended', '一時停止', '已暂停'],
      TERMINATED: ['Terminated', '解除', '已终止'],
      DOWN_PAYMENT: ['Down Payment', '前払金', '预付款'],
      PROGRESS: ['Progress', '出来高', '进度款'],
    };
    if (statusUpper[core]) return statusUpper[core][locIdx - 1];

    return core;
  }

  function translateText(rawIdText, loc) {
    if (loc === 'id') return rawIdText;
    var cached = memo[loc].get(rawIdText);
    if (cached !== undefined) return cached;

    var lead = (rawIdText.match(/^\s*/) || [''])[0];
    var trail = (rawIdText.match(/\s*$/) || [''])[0];
    var clean = norm(rawIdText);
    var out = (!clean || isProtected(clean)) ? rawIdText : (lead + translateCore(clean, loc) + trail);
    memo[loc].set(rawIdText, out);
    return out;
  }

  function isExcludedElement(el) {
    var cur = el;
    while (cur && cur.nodeType === 1) {
      if (SKIP_TAGS[cur.tagName] || cur.hasAttribute('data-no-translate')) return true;
      cur = cur.parentElement;
    }
    return false;
  }

  function processSubtree(rootNode, targetLoc, sourceLocIfNew) {
    if (!rootNode) return;

    // 1. Walk all text nodes in a single fast pass
    var walker = document.createTreeWalker(rootNode, NodeFilter.SHOW_TEXT, {
      acceptNode: function (node) {
        if (!node.nodeValue || !node.nodeValue.trim()) return NodeFilter.FILTER_REJECT;
        var p = node.parentElement;
        if (!p || isExcludedElement(p)) return NodeFilter.FILTER_REJECT;
        return NodeFilter.FILTER_ACCEPT;
      }
    });

    var node;
    while ((node = walker.nextNode())) {
      var orig = textOrigMap.get(node);
      if (orig === undefined) {
        orig = toCanonicalId(node.nodeValue, sourceLocIfNew);
        textOrigMap.set(node, orig);
      }
      var nextVal = translateText(orig, targetLoc);
      if (node.nodeValue !== nextVal) {
        node.nodeValue = nextVal;
      }
    }

    // 2. Translate UI attributes (placeholder, title, aria-label, data-confirm)
    var elements = rootNode.nodeType === 1
      ? rootNode.querySelectorAll('[placeholder],[title],[aria-label],[data-confirm]')
      : document.querySelectorAll('[placeholder],[title],[aria-label],[data-confirm]');

    for (var i = 0; i < elements.length; i++) {
      var el = elements[i];
      if (isExcludedElement(el)) continue;
      var saved = attrOrigMap.get(el);
      if (!saved) {
        saved = {};
        attrOrigMap.set(el, saved);
      }
      for (var a = 0; a < ATTRS.length; a++) {
        var attr = ATTRS[a];
        if (!el.hasAttribute(attr)) continue;
        if (saved[attr] === undefined) {
          saved[attr] = toCanonicalId(el.getAttribute(attr) || '', sourceLocIfNew);
        }
        var trAttr = translateText(saved[attr], targetLoc);
        if (el.getAttribute(attr) !== trAttr) {
          el.setAttribute(attr, trAttr);
        }
      }
    }
  }

  function syncDropdowns(loc) {
    var selects = document.querySelectorAll('select[name="locale"]');
    for (var i = 0; i < selects.length; i++) {
      if (selects[i].value !== loc) selects[i].value = loc;
    }
  }

  function persistLocaleServer(loc) {
    try { localStorage.setItem('mytender_locale', loc); } catch (e) {}
    var secure = location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = 'mytender_locale=' + encodeURIComponent(loc) + '; path=/; max-age=31536000; SameSite=Lax' + secure;

    var csrfMeta = document.querySelector('meta[name="csrf-token"]');
    var token = csrfMeta ? csrfMeta.getAttribute('content') : '';
    if (!token) return;

    var body = new URLSearchParams();
    body.set('_token', token);
    body.set('locale', loc);
    try {
      fetch('/locale', {
        method: 'POST',
        headers: {
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': token,
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
        },
        body: body.toString(),
        credentials: 'same-origin',
        keepalive: true
      }).catch(function () {});
    } catch (e) {}
  }

  function applyLocale(targetLoc, syncServer) {
    if (SUPPORTED.indexOf(targetLoc) === -1) targetLoc = 'id';
    var prevLoc = currentLocale;
    isApplying = true;
    try {
      if (titleOrig === null) {
        titleOrig = toCanonicalId(document.title || '', prevLoc);
      }
      document.title = translateText(titleOrig, targetLoc);
      document.documentElement.setAttribute('lang', targetLoc);
      processSubtree(document.body, targetLoc, prevLoc);
      syncDropdowns(targetLoc);
      currentLocale = targetLoc;
    } finally {
      isApplying = false;
    }
    if (syncServer) {
      persistLocaleServer(targetLoc);
    }
  }

  // Observe dynamic AJAX injections (e.g. notification popover, live simulator)
  var pendingRoots = new Set();
  var flushScheduled = false;
  function setupObserver() {
    if (typeof MutationObserver === 'undefined' || !document.body) return;
    var obs = new MutationObserver(function (mutations) {
      if (isApplying || currentLocale === 'id') return;
      for (var i = 0; i < mutations.length; i++) {
        var added = mutations[i].addedNodes;
        for (var j = 0; j < added.length; j++) {
          var n = added[j];
          if (n.nodeType === 1 && !isExcludedElement(n)) pendingRoots.add(n);
          else if (n.nodeType === 3 && n.parentElement && !isExcludedElement(n.parentElement)) pendingRoots.add(n.parentElement);
        }
      }
      if (pendingRoots.size > 0 && !flushScheduled) {
        flushScheduled = true;
        Promise.resolve().then(function () {
          flushScheduled = false;
          if (isApplying || currentLocale === 'id') { pendingRoots.clear(); return; }
          isApplying = true;
          try {
            pendingRoots.forEach(function (root) {
              if (document.body.contains(root)) processSubtree(root, currentLocale, 'id');
            });
          } finally {
            pendingRoots.clear();
            isApplying = false;
          }
        });
      }
    });
    obs.observe(document.body, { childList: true, subtree: true });
  }

  function boot() {
    // Capture canonical ID baseline on initial load (and finish translating any missed strings instantly)
    applyLocale(currentLocale, false);
    setupObserver();
  }

  window.MyTenderI18n = {
    switchLocale: function (newLocale) {
      var loc = String(newLocale || 'id').toLowerCase();
      if (SUPPORTED.indexOf(loc) === -1) loc = 'id';
      applyLocale(loc, true);
    },
    getLocale: function () { return currentLocale; },
    translate: function (text, loc) { return translateText(text, loc || currentLocale); }
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
