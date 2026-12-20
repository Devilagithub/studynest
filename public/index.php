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

  <footer class="site-footer">
    <div class="container">StudyNest - built with PHP, PDO, and SQLite.</div>
  </footer>

  <script src="assets/js/app.js"></script>
</body>
</html>
