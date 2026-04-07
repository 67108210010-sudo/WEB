<?php
/**
 * activity_selector.php
 * 
 * Reusable component สำหรับ เพิ่ม/แก้ไขโครงการ
 * 
 * ตัวแปรที่ต้องส่งมาก่อน include:
 *   $pdo              — PDO connection
 *   $selected_acts    — array of ['activity_id' => id, 'details' => '...'] (ส่งมาว่างได้)
 *   $all_activities   — array ดึงจาก SELECT id, name FROM activities ORDER BY name
 */
$selected_acts  = $selected_acts  ?? [];
$all_activities = $all_activities ?? [];
?>

<!-- ==================== ACTIVITY SELECTOR COMPONENT ==================== -->
<div class="act-selector-wrap" id="actSelectorWrap">

  <!-- ── ป้ายหัวข้อ ── -->
  <label class="act-label">
    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg>
    กิจกรรม
    <span class="act-count-badge" id="actCountBadge">0</span>
  </label>

  <!-- ── Dropdown trigger ── -->
  <div class="act-dropdown-wrap">
    <button type="button" class="act-trigger" id="actTrigger" aria-expanded="false" aria-haspopup="listbox">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
      <input type="text" id="actSearch" class="act-search-input" placeholder="ค้นหาและเลือกกิจกรรม..." autocomplete="off" aria-label="ค้นหากิจกรรม">
      <svg class="act-caret" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
    </button>

    <!-- ── Dropdown panel ── -->
    <div class="act-panel" id="actPanel" role="listbox" aria-multiselectable="true" aria-label="รายการกิจกรรม">
      <div class="act-panel-inner" id="actPanelInner">
        <?php foreach ($all_activities as $act): ?>
        <div class="act-option"
             role="option"
             data-id="<?= (int)$act['id'] ?>"
             data-name="<?= htmlspecialchars($act['name'], ENT_QUOTES) ?>"
             aria-selected="false">
          <span class="act-option-check">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
          </span>
          <span class="act-option-name"><?= htmlspecialchars($act['name']) ?></span>
        </div>
        <?php endforeach; ?>
        <div class="act-empty" id="actEmpty" style="display:none;">ไม่พบกิจกรรมที่ค้นหา</div>
      </div>

      <?php if (isAdmin()): ?>
      <!-- ปุ่มเพิ่มกิจกรรมใหม่ (เฉพาะ admin) -->
      <div class="act-panel-footer" id="actAddNewWrap" style="display:none;">
        <button type="button" class="act-add-new-btn" id="actAddNewBtn">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          เพิ่ม "<span id="actNewName"></span>" เป็นกิจกรรมใหม่
        </button>
      </div>
      <?php endif; ?>
    </div>
  </div><!-- /.act-dropdown-wrap -->

  <!-- ── รายการกิจกรรมที่เลือกแล้ว พร้อมช่องรายละเอียด ── -->
  <div class="act-selected-list" id="actSelectedList">
    <!-- JS จะ render chips + detail textareas ที่นี่ -->
  </div>

  <!-- hidden inputs จะถูก inject โดย JS -->
  <div id="actHiddenInputs"></div>

</div><!-- /.act-selector-wrap -->

<!-- ==================== STYLES ==================== -->
<style>
/* ─── Reset scope ─── */
.act-selector-wrap *, .act-selector-wrap *::before, .act-selector-wrap *::after { box-sizing: border-box; }

/* ─── Wrap ─── */
.act-selector-wrap { font-family: inherit; margin-bottom: 1rem; }

/* ─── Label ─── */
.act-label {
  display: flex; align-items: center; gap: 6px;
  font-size: .8125rem; font-weight: 600; color: #3d2b1f;
  margin-bottom: 6px; letter-spacing: .01em;
}
.act-count-badge {
  display: inline-flex; align-items: center; justify-content: center;
  min-width: 20px; height: 20px; padding: 0 6px;
  background: #8B4513; color: #fff;
  font-size: .7rem; font-weight: 700; border-radius: 999px;
  transition: transform .2s, background .2s;
}
.act-count-badge.bump { transform: scale(1.35); }

/* ─── Dropdown wrapper ─── */
.act-dropdown-wrap { position: relative; }

/* ─── Trigger button ─── */
.act-trigger {
  width: 100%; display: flex; align-items: center; gap: 8px;
  padding: 0 12px; height: 42px;
  background: #fff; border: 1.5px solid #d4b896;
  border-radius: 8px; cursor: text; transition: border-color .15s, box-shadow .15s;
}
.act-trigger:focus-within {
  border-color: #8B4513; box-shadow: 0 0 0 3px rgba(139,69,19,.12);
  outline: none;
}
.act-search-input {
  flex: 1; border: none; outline: none; background: transparent;
  font-size: .875rem; color: #1a1a1a; min-width: 0;
}
.act-search-input::placeholder { color: #aaa; }
.act-caret {
  color: #8B4513; transition: transform .2s; flex-shrink: 0;
}
.act-trigger[aria-expanded="true"] .act-caret { transform: rotate(180deg); }

/* ─── Panel ─── */
.act-panel {
  position: absolute; top: calc(100% + 5px); left: 0; right: 0; z-index: 1050;
  background: #fff; border: 1.5px solid #d4b896;
  border-radius: 10px; box-shadow: 0 8px 30px rgba(0,0,0,.12);
  display: none; overflow: hidden;
  animation: actSlideIn .15s ease;
}
.act-panel.open { display: block; }
@keyframes actSlideIn {
  from { opacity: 0; transform: translateY(-6px); }
  to   { opacity: 1; transform: translateY(0); }
}
.act-panel-inner { max-height: 220px; overflow-y: auto; padding: 6px; }
.act-panel-inner::-webkit-scrollbar { width: 4px; }
.act-panel-inner::-webkit-scrollbar-track { background: transparent; }
.act-panel-inner::-webkit-scrollbar-thumb { background: #d4b896; border-radius: 99px; }

/* ─── Option ─── */
.act-option {
  display: flex; align-items: center; gap: 10px;
  padding: 9px 10px; border-radius: 7px; cursor: pointer;
  transition: background .12s; user-select: none;
}
.act-option:hover { background: #fdf6f0; }
.act-option.selected { background: #fef3eb; }
.act-option-check {
  width: 18px; height: 18px; flex-shrink: 0;
  border: 1.5px solid #d4b896; border-radius: 5px;
  display: flex; align-items: center; justify-content: center;
  color: transparent; transition: background .15s, border-color .15s, color .15s;
}
.act-option.selected .act-option-check {
  background: #8B4513; border-color: #8B4513; color: #fff;
}
.act-option-name { font-size: .875rem; color: #2d1a0e; line-height: 1.3; }

/* ─── Empty ─── */
.act-empty { padding: 16px; text-align: center; font-size: .8125rem; color: #999; }

/* ─── Panel footer (add new) ─── */
.act-panel-footer {
  border-top: 1px solid #f0e4d8; padding: 8px;
}
.act-add-new-btn {
  width: 100%; display: flex; align-items: center; gap: 7px;
  padding: 8px 12px; background: #fdf6f0; border: 1.5px dashed #d4b896;
  border-radius: 7px; color: #8B4513; font-size: .8125rem; font-weight: 600;
  cursor: pointer; transition: background .15s, border-color .15s;
}
.act-add-new-btn:hover { background: #ffeedd; border-color: #8B4513; }

/* ─── Selected list ─── */
.act-selected-list { margin-top: 10px; display: flex; flex-direction: column; gap: 10px; }

/* ─── Activity card ─── */
.act-card {
  background: #fff; border: 1.5px solid #e8d5c4;
  border-radius: 10px; overflow: hidden;
  transition: box-shadow .15s;
  animation: actCardIn .2s ease;
}
.act-card:hover { box-shadow: 0 3px 12px rgba(139,69,19,.1); }
@keyframes actCardIn {
  from { opacity: 0; transform: translateY(-8px) scale(.98); }
  to   { opacity: 1; transform: translateY(0) scale(1); }
}
.act-card-header {
  display: flex; align-items: center; gap: 10px;
  padding: 10px 12px; background: #fdf6f0; cursor: pointer;
  user-select: none;
}
.act-card-icon {
  width: 28px; height: 28px; border-radius: 7px;
  background: #8B4513; color: #fff;
  display: flex; align-items: center; justify-content: center;
  font-size: .75rem; font-weight: 700; flex-shrink: 0;
}
.act-card-name {
  flex: 1; font-size: .875rem; font-weight: 600; color: #2d1a0e;
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.act-card-toggle {
  width: 22px; height: 22px; display: flex; align-items: center; justify-content: center;
  color: #8B4513; transition: transform .2s; flex-shrink: 0;
}
.act-card.expanded .act-card-toggle { transform: rotate(180deg); }
.act-card-remove {
  width: 28px; height: 28px; display: flex; align-items: center; justify-content: center;
  background: none; border: none; color: #c0392b; cursor: pointer;
  border-radius: 6px; transition: background .12s; flex-shrink: 0;
  padding: 0;
}
.act-card-remove:hover { background: #fdecea; }

/* ─── Card body (detail textarea) ─── */
.act-card-body { padding: 12px; border-top: 1px solid #f0e4d8; }
.act-card-body label {
  font-size: .75rem; font-weight: 600; color: #8B4513; margin-bottom: 5px; display: block;
}
.act-detail-textarea {
  width: 100%; min-height: 80px; padding: 9px 11px;
  border: 1.5px solid #e8d5c4; border-radius: 7px;
  font-size: .8125rem; font-family: inherit; color: #1a1a1a;
  resize: vertical; transition: border-color .15s, box-shadow .15s;
  background: #fafafa;
}
.act-detail-textarea:focus {
  border-color: #8B4513; box-shadow: 0 0 0 3px rgba(139,69,19,.1);
  outline: none; background: #fff;
}
.act-detail-textarea::placeholder { color: #bbb; }

/* ─── Empty state ─── */
.act-empty-state {
  display: flex; flex-direction: column; align-items: center; gap: 6px;
  padding: 18px; border: 1.5px dashed #e8d5c4; border-radius: 10px;
  color: #bbb; font-size: .8125rem; text-align: center;
}
.act-empty-state svg { opacity: .4; }
</style>

<!-- ==================== SCRIPT ==================== -->
<script>
(function () {
  /* ── Initial data from PHP ── */
  const ALL_ACTS = <?= json_encode(array_values($all_activities)) ?>;
  const INIT_SELECTED = <?= json_encode(array_values($selected_acts)) ?>;
  const CSRF = document.querySelector('input[name="csrf_token"]')?.value ?? '';
  const IS_ADMIN = <?= isAdmin() ? 'true' : 'false' ?>;

  /* ── State ── */
  // selected = [ { id, name, details } ]
  let selected = [];

  /* ── DOM refs ── */
  const trigger      = document.getElementById('actTrigger');
  const searchInput  = document.getElementById('actSearch');
  const panel        = document.getElementById('actPanel');
  const panelInner   = document.getElementById('actPanelInner');
  const emptyMsg     = document.getElementById('actEmpty');
  const selectedList = document.getElementById('actSelectedList');
  const hiddenInputs = document.getElementById('actHiddenInputs');
  const countBadge   = document.getElementById('actCountBadge');
  const addNewWrap   = document.getElementById('actAddNewWrap');
  const addNewBtn    = document.getElementById('actAddNewBtn');
  const addNewName   = document.getElementById('actNewName');

  /* ──────────────────────────────────────────────
     INIT — hydrate from PHP data (edit mode)
  ─────────────────────────────────────────────── */
  INIT_SELECTED.forEach(item => {
    const act = ALL_ACTS.find(a => a.id == item.activity_id);
    if (act) selected.push({ id: act.id, name: act.name, details: item.details || '' });
  });
  renderAll();

  /* ──────────────────────────────────────────────
     DROPDOWN OPEN / CLOSE
  ─────────────────────────────────────────────── */
  trigger.addEventListener('click', (e) => {
    if (e.target === searchInput) return; // let input focus naturally
    togglePanel();
  });
  searchInput.addEventListener('focus', () => openPanel());
  searchInput.addEventListener('input', filterOptions);

  document.addEventListener('click', (e) => {
    if (!document.getElementById('actSelectorWrap').contains(e.target)) closePanel();
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closePanel();
  });

  function openPanel() {
    panel.classList.add('open');
    trigger.setAttribute('aria-expanded', 'true');
  }
  function closePanel() {
    panel.classList.remove('open');
    trigger.setAttribute('aria-expanded', 'false');
    searchInput.value = '';
    filterOptions();
  }
  function togglePanel() {
    panel.classList.contains('open') ? closePanel() : openPanel();
    if (panel.classList.contains('open')) searchInput.focus();
  }

  /* ──────────────────────────────────────────────
     FILTER OPTIONS
  ─────────────────────────────────────────────── */
  function filterOptions() {
    const term = searchInput.value.trim().toLowerCase();
    let visible = 0;
    panelInner.querySelectorAll('.act-option').forEach(opt => {
      const match = opt.dataset.name.toLowerCase().includes(term);
      opt.style.display = match ? '' : 'none';
      if (match) visible++;
    });
    emptyMsg.style.display = visible === 0 ? '' : 'none';

    // "Add new" button
    if (IS_ADMIN && term.length >= 1) {
      const exactMatch = ALL_ACTS.some(a => a.name.toLowerCase() === term);
      if (!exactMatch) {
        if (addNewWrap) {
          addNewName.textContent = searchInput.value.trim();
          addNewWrap.style.display = '';
        }
      } else {
        if (addNewWrap) addNewWrap.style.display = 'none';
      }
    } else {
      if (addNewWrap) addNewWrap.style.display = 'none';
    }
  }

  /* ──────────────────────────────────────────────
     SELECT / DESELECT OPTION
  ─────────────────────────────────────────────── */
  panelInner.addEventListener('click', (e) => {
    const opt = e.target.closest('.act-option');
    if (!opt) return;
    const id   = parseInt(opt.dataset.id);
    const name = opt.dataset.name;
    toggleActivity(id, name);
  });

  function toggleActivity(id, name) {
    const idx = selected.findIndex(s => s.id === id);
    if (idx === -1) {
      // เพิ่ม
      selected.push({ id, name, details: '' });
      renderAll();
      // scroll card ใหม่ให้เห็น
      setTimeout(() => {
        const card = selectedList.querySelector(`[data-card-id="${id}"]`);
        if (card) {
          card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
          // auto-expand card ใหม่
          expandCard(card);
        }
      }, 50);
    } else {
      // ลบออก — confirm ถ้ามี details
      if (selected[idx].details.trim()) {
        if (!confirm(`ลบกิจกรรม "${name}" และรายละเอียดที่กรอกไปแล้วออก?`)) return;
      }
      selected.splice(idx, 1);
      renderAll();
    }
  }

  /* ──────────────────────────────────────────────
     ADD NEW ACTIVITY (admin AJAX)
  ─────────────────────────────────────────────── */
  if (addNewBtn) {
    addNewBtn.addEventListener('click', async () => {
      const newName = searchInput.value.trim();
      if (!newName) return;

      addNewBtn.disabled = true;
      addNewBtn.textContent = 'กำลังเพิ่ม...';

      try {
        const fd = new FormData();
        fd.append('name', newName);
        fd.append('csrf_token', CSRF);
        const res  = await fetch('add_activity_ajax.php', { method: 'POST', body: fd });
        const data = await res.json();

        if (data.error) throw new Error(data.error);

        // เพิ่มเข้า ALL_ACTS และ option list
        if (!ALL_ACTS.find(a => a.id == data.id)) {
          ALL_ACTS.push({ id: data.id, name: data.name });
          const opt = document.createElement('div');
          opt.className = 'act-option';
          opt.setAttribute('role', 'option');
          opt.setAttribute('aria-selected', 'false');
          opt.dataset.id   = data.id;
          opt.dataset.name = data.name;
          opt.innerHTML = `
            <span class="act-option-check">
              <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
            </span>
            <span class="act-option-name">${escHtml(data.name)}</span>`;
          panelInner.insertBefore(opt, emptyMsg);
        }

        toggleActivity(data.id, data.name);
        closePanel();
      } catch (err) {
        alert('เพิ่มกิจกรรมไม่สำเร็จ: ' + err.message);
      } finally {
        addNewBtn.disabled = false;
        addNewBtn.innerHTML = `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg> เพิ่ม "<span id="actNewName">${escHtml(searchInput.value)}</span>" เป็นกิจกรรมใหม่`;
      }
    });
  }

  /* ──────────────────────────────────────────────
     RENDER ALL
  ─────────────────────────────────────────────── */
  function renderAll() {
    syncOptionStates();
    renderSelectedList();
    renderHiddenInputs();
    updateBadge();
    updateProgress();
  }

  function syncOptionStates() {
    panelInner.querySelectorAll('.act-option').forEach(opt => {
      const isSelected = selected.some(s => s.id === parseInt(opt.dataset.id));
      opt.classList.toggle('selected', isSelected);
      opt.setAttribute('aria-selected', isSelected);
    });
  }

  function renderSelectedList() {
    if (selected.length === 0) {
      selectedList.innerHTML = `
        <div class="act-empty-state">
          <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg>
          <span>ยังไม่ได้เลือกกิจกรรม<br>คลิกช่องด้านบนเพื่อเลือก</span>
        </div>`;
      return;
    }

    // preserve existing textarea values (don't wipe if user typed)
    const existingDetails = {};
    selectedList.querySelectorAll('.act-card').forEach(card => {
      const id = parseInt(card.dataset.cardId);
      const ta = card.querySelector('.act-detail-textarea');
      if (ta) existingDetails[id] = ta.value;
    });

    selectedList.innerHTML = selected.map((item, idx) => {
      const initials = item.name.slice(0, 2).toUpperCase();
      const details  = existingDetails[item.id] ?? item.details;
      return `
      <div class="act-card expanded" data-card-id="${item.id}" data-idx="${idx}">
        <div class="act-card-header" role="button" aria-expanded="true">
          <div class="act-card-icon">${escHtml(initials)}</div>
          <span class="act-card-name" title="${escHtml(item.name)}">${escHtml(item.name)}</span>
          <svg class="act-card-toggle" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
          <button type="button" class="act-card-remove" aria-label="ลบกิจกรรม ${escHtml(item.name)}" data-remove-id="${item.id}">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
          </button>
        </div>
        <div class="act-card-body">
          <label>รายละเอียดกิจกรรม (ไม่บังคับ)</label>
          <textarea class="act-detail-textarea"
                    placeholder="อธิบายสิ่งที่ได้ดำเนินการในกิจกรรมนี้..."
                    data-act-id="${item.id}"
                    rows="3">${escHtml(details)}</textarea>
        </div>
      </div>`;
    }).join('');

    // Events สำหรับ card ที่ render ใหม่
    selectedList.querySelectorAll('.act-card-header').forEach(h => {
      h.addEventListener('click', (e) => {
        if (e.target.closest('.act-card-remove')) return;
        toggleCard(h.closest('.act-card'));
      });
    });
    selectedList.querySelectorAll('.act-card-remove').forEach(btn => {
      btn.addEventListener('click', () => {
        const id = parseInt(btn.dataset.removeId);
        const item = selected.find(s => s.id === id);
        if (item?.details?.trim()) {
          if (!confirm(`ลบกิจกรรม "${item.name}" และรายละเอียดออก?`)) return;
        }
        selected = selected.filter(s => s.id !== id);
        renderAll();
      });
    });
    selectedList.querySelectorAll('.act-detail-textarea').forEach(ta => {
      ta.addEventListener('input', () => {
        const id = parseInt(ta.dataset.actId);
        const s  = selected.find(s => s.id === id);
        if (s) s.details = ta.value;
        renderHiddenInputs();
        updateProgress();
      });
    });
  }

  function expandCard(card) {
    card.classList.add('expanded');
    const body = card.querySelector('.act-card-body');
    if (body) body.style.display = '';
    const ta = card.querySelector('.act-detail-textarea');
    if (ta) setTimeout(() => ta.focus(), 80);
  }

  function toggleCard(card) {
    const isExpanded = card.classList.contains('expanded');
    const body = card.querySelector('.act-card-body');
    if (isExpanded) {
      card.classList.remove('expanded');
      if (body) body.style.display = 'none';
    } else {
      card.classList.add('expanded');
      if (body) body.style.display = '';
    }
  }

  /* ──────────────────────────────────────────────
     HIDDEN INPUTS (ส่งค่าไปกับ form)
  ─────────────────────────────────────────────── */
  function renderHiddenInputs() {
    hiddenInputs.innerHTML = selected.map(s => `
      <input type="hidden" name="activities[]"         value="${s.id}">
      <input type="hidden" name="activity_details[${s.id}]" value="${escAttr(s.details)}">
    `).join('');
  }

  /* ──────────────────────────────────────────────
     AUTO-CALCULATE PROGRESS
  ─────────────────────────────────────────────── */
  function updateProgress() {
    const progressInput = document.getElementById('progressInput');
    const progressBar   = document.getElementById('progressBar');
    const progressLabel = document.getElementById('progressLabel');
    if (!progressInput) return;

    // คำนวณจาก province + district + strategy + sub_project + activities
    let score = 0;
    const province   = document.querySelector('[name="province_id"]')?.value;
    const district   = document.querySelector('[name="district_id"]')?.value;
    const strategy   = document.querySelector('[name="strategy_id"]')?.value;
    const subProject = document.querySelector('[name="sub_project_id"]')?.value
                    || document.querySelector('[name="sub_project_name"]')?.value?.trim();

    if (province   && province   !== '') score += 20;
    if (district   && district   !== '') score += 20;
    if (strategy   && strategy   !== '') score += 20;
    if (subProject && subProject !== '') score += 20;
    if (selected.length >= 1)            score += 20;

    progressInput.value = score;
    if (progressBar)   progressBar.style.width = score + '%';
    if (progressLabel) progressLabel.textContent = score + '%';
  }

  /* ──────────────────────────────────────────────
     BADGE
  ─────────────────────────────────────────────── */
  function updateBadge() {
    countBadge.textContent = selected.length;
    countBadge.classList.toggle('bump', true);
    setTimeout(() => countBadge.classList.remove('bump'), 200);
  }

  /* ──────────────────────────────────────────────
     UTILS
  ─────────────────────────────────────────────── */
  function escHtml(s) {
    return String(s)
      .replace(/&/g,'&amp;').replace(/</g,'&lt;')
      .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }
  function escAttr(s) {
    return String(s).replace(/"/g,'&quot;').replace(/'/g,'&#39;');
  }

  // Trigger progress update when other fields change
  ['province_id','district_id','strategy_id','sub_project_id','sub_project_name'].forEach(name => {
    document.querySelectorAll(`[name="${name}"]`).forEach(el => {
      el.addEventListener('change', updateProgress);
      el.addEventListener('input',  updateProgress);
    });
  });

  // Initial run
  renderAll();
})();
</script>