// Home page: courses come from the API/database, never from a hard-coded array.
async function loadCourses() {
  const grid = document.getElementById('course-grid');
  const status = document.getElementById('course-status');
  try {
    const res = await fetch('api/courses.php');
    if (!res.ok) throw new Error('API error');
    const data = await res.json();
    status.textContent = data.data.length + ' courses available now.';
    grid.innerHTML = data.data.map(courseCard).join('');
  } catch (err) {
    status.innerHTML = '<span class="error">Could not load courses. ' +
      'Run: php database/migrate.php --seed</span>';
  }
}

function escapeHtml(text) {
  const div = document.createElement('div');
  div.textContent = text;
  return div.innerHTML;
}

function courseCard(c) {
  return `
    <article class="card">
      <div class="card-top">
        <span class="badge">${escapeHtml(c.category)}</span>
        <span class="badge level">${escapeHtml(c.level)}</span>
      </div>
      <h3><a href="/course/?slug=${encodeURIComponent(c.slug)}">${escapeHtml(c.title)}</a></h3>
      <p class="desc">${escapeHtml(c.description)}</p>
      <div class="card-meta">
        <span>By ${escapeHtml(c.instructor_name)} &middot; ${c.lesson_count} lessons</span>
        <span class="price">$${c.price.toFixed(2)}</span>
      </div>
      <p style="margin-top:14px"><a class="btn" href="/course/?slug=${encodeURIComponent(c.slug)}">Select this course</a></p>
    </article>`;
}

loadCourses();
