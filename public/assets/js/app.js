// Home catalogue (Day 5): server search/filters/sort/pagination via API.
// State lives in the URL query string, so refresh and Back/Forward work.
const state = { q: '', category: '', level: '', sort: 'newest', page: 1 };
let debounceTimer = null;
let requestSeq = 0;

const el = (id) => document.getElementById(id);

function readUrl() {
  const p = new URLSearchParams(location.search);
  state.q = p.get('q') || '';
  state.category = p.get('category') || '';
  state.level = p.get('level') || '';
  state.sort = ['newest','price_asc','price_desc','title_asc'].includes(p.get('sort')) ? p.get('sort') : 'newest';
  state.page = Math.max(1, parseInt(p.get('page'), 10) || 1);
}
function writeUrl(push) {
  const p = new URLSearchParams();
  if (state.q) p.set('q', state.q);
  if (state.category) p.set('category', state.category);
  if (state.level) p.set('level', state.level);
  if (state.sort !== 'newest') p.set('sort', state.sort);
  if (state.page > 1) p.set('page', state.page);
  const url = location.pathname + (p.toString() ? '?' + p : '') + '#courses';
  if (push) history.pushState(state, '', url); else history.replaceState(state, '', url);
}
function syncControls() {
  el('course-search').value = state.q;
  el('clear-search').hidden = !state.q;
  el('filter-level').value = state.level;
  el('filter-sort').value = state.sort;
  const cat = el('filter-category');
  if ([...cat.options].some(o => o.value === state.category)) cat.value = state.category;
}
function activeText(total) {
  const parts = [];
  if (state.q) parts.push('search "' + state.q + '"');
  if (state.category) parts.push(state.category);
  if (state.level) parts.push(state.level);
  const label = total + (total === 1 ? ' course' : ' courses') + ' found';
  el('active-filters').textContent = parts.length ? label + ' — filters: ' + parts.join(', ') : label;
  el('course-status').textContent = label + '.';
}
async function loadCourses(push) {
  const seq = ++requestSeq;
  const grid = el('course-grid');
  grid.setAttribute('aria-busy', 'true');
  el('course-status').textContent = 'Loading courses...';
  const p = new URLSearchParams({ q: state.q, category: state.category, level: state.level, sort: state.sort, page: state.page });
  try {
    const res = await fetch('api/courses.php?' + p);
    if (!res.ok) throw new Error('API error');
    const data = await res.json();
    if (seq !== requestSeq) return; // a newer request already won
    const meta = data.meta || { total: data.data.length, page: 1, total_pages: 1, categories: [] };
    state.page = meta.page;
    const cat = el('filter-category');
    const current = state.category;
    cat.innerHTML = '<option value="">All categories</option>' +
      (meta.categories || []).map(c => `<option value="${escapeHtml(c)}">${escapeHtml(c)}</option>`).join('');
    cat.value = current;
    grid.innerHTML = data.data.map(courseCard).join('');
    el('course-empty').hidden = data.data.length > 0;
    activeText(meta.total);
    renderPagination(meta);
    writeUrl(push);
  } catch (err) {
    if (seq !== requestSeq) return;
    // Friendly error with a retry option; the page never goes blank.
    el('course-grid').innerHTML = '';
    el('course-empty').hidden = true;
    el('course-status').innerHTML =
      '<span class="error">Sorry, courses could not be loaded. ' +
      'Please check your connection and try again.</span> ' +
      '<button type="button" id="retry-courses" class="control-btn">Retry</button>';
    el('retry-courses').addEventListener('click', () => loadCourses(false));
  } finally {
    if (seq === requestSeq) grid.setAttribute('aria-busy', 'false');
  }
}
function renderPagination(meta) {
  const nav = el('course-pagination');
  if (meta.total_pages <= 1) { nav.innerHTML = ''; return; }
  let html = `<button type="button" data-page="${meta.page - 1}" ${meta.page <= 1 ? 'disabled' : ''}>Previous</button>`;
  for (let i = 1; i <= meta.total_pages; i++) {
    html += `<button type="button" data-page="${i}" class="${i === meta.page ? 'current' : ''}" ${i === meta.page ? 'aria-current="page"' : ''}>${i}</button>`;
  }
  html += `<button type="button" data-page="${meta.page + 1}" ${meta.page >= meta.total_pages ? 'disabled' : ''}>Next</button>`;
  nav.innerHTML = html;
  nav.querySelectorAll('button[data-page]').forEach(b => b.addEventListener('click', () => {
    state.page = parseInt(b.dataset.page, 10);
    loadCourses(true);
    el('courses').scrollIntoView({ behavior: 'smooth' });
  }));
}
function filterChanged() { state.page = 1; loadCourses(true); }
function resetFilters() {
  Object.assign(state, { q: '', category: '', level: '', sort: 'newest', page: 1 });
  syncControls(); loadCourses(true);
}
function escapeHtml(text) {
  const div = document.createElement('div');
  div.textContent = text ?? '';
  return div.innerHTML;
}
function courseCard(c) {
  const price = c.price === 0 ? 'Free' : '$' + c.price.toFixed(2);
  return `
    <article class="card">
      <img class="card-cover" src="${escapeHtml(c.cover_image || '/assets/img/course-placeholder.svg')}"
           alt="" loading="lazy"
           onerror="this.onerror=null;this.src='/assets/img/course-placeholder.svg'">
      <div class="card-top">
        <span class="badge">${escapeHtml(c.category)}</span>
        <span class="badge level">${escapeHtml(c.level)}</span>
      </div>
      <h3><a href="/course/?slug=${encodeURIComponent(c.slug)}">${escapeHtml(c.title)}</a></h3>
      <p class="desc">${escapeHtml(c.description)}</p>
      <div class="card-meta">
        <span>By ${escapeHtml(c.instructor_name)} &middot; ${c.lesson_count} lessons</span>
        <span class="price">${price}</span>
      </div>
      <p style="margin-top:14px"><a class="btn" href="/course/?slug=${encodeURIComponent(c.slug)}">Select this course</a></p>
    </article>`;
}
el('course-search').addEventListener('input', (e) => {
  state.q = e.target.value.trim();
  el('clear-search').hidden = !state.q;
  clearTimeout(debounceTimer);
  debounceTimer = setTimeout(filterChanged, 300); // debounce typing
});
el('clear-search').addEventListener('click', () => { state.q = ''; syncControls(); filterChanged(); });
el('filter-category').addEventListener('change', (e) => { state.category = e.target.value; filterChanged(); });
el('filter-level').addEventListener('change', (e) => { state.level = e.target.value; filterChanged(); });
el('filter-sort').addEventListener('change', (e) => { state.sort = e.target.value; filterChanged(); });
el('reset-filters').addEventListener('click', resetFilters);
el('empty-reset').addEventListener('click', resetFilters);
window.addEventListener('popstate', () => { readUrl(); syncControls(); loadCourses(false); });
readUrl(); syncControls(); loadCourses(false);

// Last-resort fallback: an unexpected script error shows a friendly
// message with a reload option instead of a blank screen.
window.addEventListener('error', () => {
  const status = el('course-status');
  if (status && !el('course-grid').children.length) {
    status.innerHTML = '<span class="error">Something went wrong on this page.</span> ' +
      '<button type="button" class="control-btn" onclick="location.reload()">Reload page</button>';
  }
});
