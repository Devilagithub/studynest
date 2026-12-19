<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>StudyNest - Learn something new</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
  <header class="site-header">
    <div class="container header-inner">
      <a class="logo" href="#">Study<span>Nest</span></a>
      <nav>
        <a href="#courses">Courses</a>
        <a href="#about">About</a>
      </nav>
    </div>
  </header>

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

  <section class="container about" id="about">
    <h2>How StudyNest works</h2>
    <div class="steps">
      <div class="step"><strong>1. Pick a course</strong><p>Choose a category and level that fits your goal.</p></div>
      <div class="step"><strong>2. Follow the lessons</strong><p>Lessons are ordered, so you always know what comes next.</p></div>
      <div class="step"><strong>3. Track your progress</strong><p>Your enrolment stores your progress percentage as you learn.</p></div>
    </div>
  </section>

  <footer class="site-footer">
    <div class="container">StudyNest - built with PHP, PDO, and SQLite.</div>
  </footer>

  <script src="assets/js/app.js"></script>
</body>
</html>
