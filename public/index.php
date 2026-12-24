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
      <h2>Featured courses</h2>
      <p id="course-status">Loading courses from the database...</p>
    </div>
    <div class="grid" id="course-grid"></div>
  </main>

  <script src="/assets/js/app.js?v=2"></script>
<?php echo View::footer(); ?>
