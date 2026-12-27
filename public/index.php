<?php
declare(strict_types=1);

/** Home page: live course cards plus role-aware header (Day 2). */
require dirname(__DIR__) . '/src/bootstrap.php';

use StudyNest\View;

$user = $auth->user();
echo View::header($user, 'Learn something new');
?>
  <section class="hero">
    <div class="container">
      <h1>Learn something new, one lesson at a time.</h1>
      <p>Practical courses taught by working instructors, with clear lessons
         and progress you can actually see.</p>
      <a class="btn" href="#courses">Browse courses</a>
    </div>
  </section>

  <main class="container" id="courses">
    <div class="section-head">
      <h2>Browse courses</h2>
      <p id="course-status">Loading courses from the database...</p>
    </div>
    <form class="catalogue-controls" id="catalogue-controls" aria-label="Search and filter courses">
      <div class="search-row">
        <label class="visually-hidden" for="course-search">Search courses</label>
        <input id="course-search" type="search" placeholder="Search courses..." autocomplete="off">
        <button type="button" id="clear-search" class="control-btn" hidden>Clear</button>
      </div>
      <div class="filter-row">
        <label>Category
          <select id="filter-category"><option value="">All categories</option></select>
        </label>
        <label>Level
          <select id="filter-level">
            <option value="">All levels</option><option>Beginner</option>
            <option>Intermediate</option><option>Advanced</option>
          </select>
        </label>
        <label>Sort by
          <select id="filter-sort">
            <option value="newest">Newest first</option>
            <option value="price_asc">Price: low to high</option>
            <option value="price_desc">Price: high to low</option>
            <option value="title_asc">Title: A to Z</option>
          </select>
        </label>
        <button type="button" id="reset-filters" class="control-btn">Reset filters</button>
      </div>
      <p id="active-filters" class="active-filters" aria-live="polite"></p>
    </form>
    <div class="grid" id="course-grid" aria-busy="false"></div>
    <div id="course-empty" class="empty-state card" hidden>
      <h3>No courses found</h3>
      <p>Try a different search or filter.</p>
      <p style="margin-top:14px"><button type="button" id="empty-reset" class="btn">Reset filters</button></p>
    </div>
    <nav class="pagination" id="course-pagination" aria-label="Course pages"></nav>
  </main>

  <script src="/assets/js/app.js?v=3"></script>
<?php echo View::footer(); ?>
