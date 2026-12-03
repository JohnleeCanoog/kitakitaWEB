<!DOCTYPE html>
<html lang="en">
<head>
  <!-- CSRF token: script.js sends it with every request that changes data -->
  <meta name="csrf-token" content="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="KitaKita helps students find short-term, part-time jobs near campus from verified local employers.">
  <title>KitaKita - Student Gig Platform</title>

  <!-- Open the connections to the CDNs early so the CSS and font arrive sooner -->
  <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

  <!-- Bootstrap 5 + Bootstrap Icons + Google Font -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

  <!-- Browser tab icon + address-bar color on phones -->
  <link rel="icon" type="image/png" href="favicon.png?v=2">
  <link rel="apple-touch-icon" href="favicon.png?v=2">
  <meta name="theme-color" content="#05606f">

  <!-- Leaflet's CSS is loaded at the end of the page (only the maps after log in need it),
       so it does not hold up the first paint. -->

  <!-- Our own styles -->
  <link href="style.css?v=<?= @filemtime(__DIR__ . '/../public/style.css') ?: 1 ?>" rel="stylesheet">
</head>
<body>

<!-- Keyboard users: the first Tab shows this link; Enter jumps past the menus to the page content. -->
<a href="#publicMain" class="skip-link" id="skipLink">Skip to main content</a>

<!-- =====================================================================
     PUBLIC AREA: Features page -> Landing (choose role) -> Log in / Create account
     ===================================================================== -->
<div id="publicArea">

  <!-- Top menu of the features page (script.js hides it on the other public screens) -->
  <nav class="navbar public-nav sticky-top" id="publicNav" aria-label="Main">
    <div class="container">
      <a href="#top" class="navbar-brand p-0 m-0" data-action="scroll-to" data-id="top"><img src="logo-horizontal.png?v=2" alt="KitaKita home" class="logo-nav" width="265" height="88"></a>
      <div class="d-none d-md-flex gap-4 small fw-semibold">
        <a href="#features" class="text-decoration-none link-brand" data-action="scroll-to" data-id="features">Features</a>
        <a href="#how" class="text-decoration-none link-brand" data-action="scroll-to" data-id="how">How it works</a>
        <a href="#safety" class="text-decoration-none link-brand" data-action="scroll-to" data-id="safety">Safety</a>
        <a href="#faq" class="text-decoration-none link-brand" data-action="scroll-to" data-id="faq">FAQ</a>
      </div>
      <button type="button" class="btn btn-brand btn-sm px-3" data-action="go-screen" data-id="choose">Get started</button>
    </div>
  </nav>

  <main id="publicMain" tabindex="-1">

  <!-- ---------- FEATURES PAGE (what visitors see first) ---------- -->
  <section id="screen-welcome" class="screen">

    <header class="hero-band" id="top">
      <div class="container py-5">
        <div class="row align-items-center g-4 g-lg-5">
          <div class="col-lg-6">
            <span class="badge badge-soft mb-3">Part-time work that fits your class schedule</span>
            <h1 class="display-4 fw-bold hero-title">Earn between <span class="hero-accent">classes.</span></h1>
            <p class="lead text-muted my-4">KitaKita connects students who need extra income with verified local employers who need short-term help, safely and close to home.</p>
            <div class="d-grid d-sm-flex gap-3">
              <button class="btn btn-brand btn-lg" data-action="go-screen" data-id="choose">Get started <i class="bi bi-arrow-right ms-1"></i></button>
              <button class="btn btn-outline-brand btn-lg" data-action="scroll-to" data-id="features">See features</button>
            </div>
            <div class="hero-proof mt-4">
              <span><i class="bi bi-patch-check-fill"></i> ID-verified users</span>
              <span><i class="bi bi-gift"></i> Free to use</span>
              <span><i class="bi bi-geo-alt-fill"></i> Jobs on the map</span>
            </div>
          </div>
          <div class="col-lg-6">
            <div class="hero-stack" aria-hidden="true">
              <div class="card hero-card hero-card-1">
                <div class="card-body">
                  <span class="badge badge-soft mb-2">Food &amp; Beverage</span>
                  <p class="h6 mb-1">Barista Assistant (Weekend)</p>
                  <p class="small text-muted mb-2"><i class="bi bi-geo-alt"></i> Talamban, Cebu City &middot; Verified <i class="bi bi-patch-check-fill text-brand"></i></p>
                  <strong class="pay">&#8369;450<small>/day</small></strong>
                </div>
              </div>
              <div class="card hero-card hero-card-2">
                <div class="card-body">
                  <span class="badge badge-soft mb-2">Tutoring</span>
                  <p class="h6 mb-1">Grade 7 Math Tutor</p>
                  <p class="small text-muted mb-2"><i class="bi bi-geo-alt"></i> Guadalupe, Cebu City &middot; Verified <i class="bi bi-patch-check-fill text-brand"></i></p>
                  <strong class="pay">&#8369;180<small>/hr</small></strong>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </header>

    <section class="py-5" id="features">
      <div class="container">
        <div class="text-center mb-5">
          <span class="section-kicker">Features</span>
          <h2 class="fw-bold">Everything you need to find or fill a short-term job</h2>
          <p class="text-muted mx-auto section-lead">Built for working students and the small businesses, households and organizations around them.</p>
        </div>
        <div class="row g-4">
          <div class="col-md-6 col-lg-4"><div class="feature-card"><i class="bi bi-search"></i><h3 class="h6">Smart job search</h3><p>Filter by category, province and pay. Newest and highest-paying jobs are one click away.</p></div></div>
          <div class="col-md-6 col-lg-4"><div class="feature-card"><i class="bi bi-map"></i><h3 class="h6">Jobs on the map</h3><p>Every job has an exact address, from region down to barangay and purok, with a pin on the map.</p></div></div>
          <div class="col-md-6 col-lg-4"><div class="feature-card"><i class="bi bi-person-vcard"></i><h3 class="h6">Verified profiles</h3><p>Job seekers upload their COR and school ID; employers upload a valid ID. An admin checks every one.</p></div></div>
          <div class="col-md-6 col-lg-4"><div class="feature-card"><i class="bi bi-lock"></i><h3 class="h6">Locked pay &amp; terms</h3><p>Once an employer accepts you, the pay and schedule can no longer change.</p></div></div>
          <div class="col-md-6 col-lg-4"><div class="feature-card"><i class="bi bi-bell"></i><h3 class="h6">Instant updates</h3><p>Get notified when someone applies, when you are hired, and when your account is verified.</p></div></div>
          <div class="col-md-6 col-lg-4"><div class="feature-card"><i class="bi bi-star"></i><h3 class="h6">Two-way ratings</h3><p>After each finished job, employers and job seekers rate each other, so good work builds a reputation.</p></div></div>
        </div>
      </div>
    </section>

    <section class="py-5 band-soft" id="how">
      <div class="container">
        <div class="text-center mb-5">
          <span class="section-kicker">How it works</span>
          <h2 class="fw-bold">Start in minutes</h2>
        </div>
        <div class="row g-4">
          <div class="col-lg-6">
            <div class="how-panel">
              <h3 class="h5 fw-bold mb-3"><i class="bi bi-mortarboard text-brand me-2"></i>For job seekers</h3>
              <ol class="step-list">
                <li><strong>Create an account</strong> with your email and mobile number.</li>
                <li><strong>Complete your profile</strong>: background, skills, experience, COR and school ID.</li>
                <li><strong>Get verified</strong> by the KitaKita admin.</li>
                <li><strong>Apply</strong> to jobs near you and get hired.</li>
              </ol>
            </div>
          </div>
          <div class="col-lg-6">
            <div class="how-panel">
              <h3 class="h5 fw-bold mb-3"><i class="bi bi-briefcase text-brand me-2"></i>For employers</h3>
              <ol class="step-list">
                <li><strong>Create an account</strong> with your email and mobile number.</li>
                <li><strong>Add your business details</strong>, address on the map, and a valid ID.</li>
                <li><strong>Get verified</strong>, then post jobs with an exact location.</li>
                <li><strong>Review applicants</strong>: see their full profile and credentials, then hire.</li>
              </ol>
            </div>
          </div>
        </div>
      </div>
    </section>

    <section class="py-5" id="safety">
      <div class="container">
        <div class="row align-items-center g-4 g-lg-5">
          <div class="col-lg-5">
            <span class="section-kicker">Safety first</span>
            <h2 class="fw-bold">A safer way for students to work</h2>
            <p class="text-muted">Every account and every job goes through checks before anyone gets hurt or cheated.</p>
          </div>
          <div class="col-lg-7">
            <div class="row g-3">
              <div class="col-sm-6"><div class="safety-item"><i class="bi bi-shield-lock"></i><div><strong>Account protection</strong><p>Repeated wrong passwords temporarily lock an account.</p></div></div></div>
              <div class="col-sm-6"><div class="safety-item"><i class="bi bi-envelope-check"></i><div><strong>Real email only</strong><p>Fake and throw-away email addresses are blocked.</p></div></div></div>
              <div class="col-sm-6"><div class="safety-item"><i class="bi bi-shield-check"></i><div><strong>Admin review</strong><p>IDs and documents are checked before posting or applying.</p></div></div></div>
              <div class="col-sm-6"><div class="safety-item"><i class="bi bi-flag"></i><div><strong>Report button</strong><p>Unsafe jobs are reported and taken down by admins.</p></div></div></div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <section class="py-5 band-soft" id="faq">
      <div class="container faq-wrap">
        <div class="text-center mb-4">
          <span class="section-kicker">FAQ</span>
          <h2 class="fw-bold">Questions</h2>
        </div>
        <div class="accordion" id="faqList">
          <div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq1" aria-expanded="false" aria-controls="faq1">Is KitaKita free?</button></h3>
            <div id="faq1" class="accordion-collapse collapse" data-bs-parent="#faqList"><div class="accordion-body">Yes. Job seekers and employers can use KitaKita for free. A legitimate employer will never ask you to pay to get a job.</div></div></div>
          <div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq2" aria-expanded="false" aria-controls="faq2">Why do I need to upload my COR and school ID?</button></h3>
            <div id="faq2" class="accordion-collapse collapse" data-bs-parent="#faqList"><div class="accordion-body">They prove you are a currently enrolled student. Only verified job seekers can apply, which keeps employers confident and the platform safe.</div></div></div>
          <div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq3" aria-expanded="false" aria-controls="faq3">Who can see my documents?</button></h3>
            <div id="faq3" class="accordion-collapse collapse" data-bs-parent="#faqList"><div class="accordion-body">Only you, the KitaKita admins, and employers you applied to. Documents are never public.</div></div></div>
          <div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq4" aria-expanded="false" aria-controls="faq4">How long does verification take?</button></h3>
            <div id="faq4" class="accordion-collapse collapse" data-bs-parent="#faqList"><div class="accordion-body">After you complete your profile and upload your documents, a KitaKita admin reviews them. You get a notification as soon as you are approved.</div></div></div>
        </div>
      </div>
    </section>

    <section class="py-5 cta-band">
      <div class="container text-center">
        <img src="logo-wide-light.png?v=2" alt="" class="logo-cta" width="345" height="104">
        <h2 class="fw-bold text-white">Ready to start earning, or hiring?</h2>
        <p class="cta-sub mb-4">It takes less than 5 minutes to create your account.</p>
        <button type="button" class="btn btn-light btn-lg fw-semibold px-4" data-action="go-screen" data-id="choose">Get started <i class="bi bi-arrow-right ms-1"></i></button>
      </div>
    </section>
  </section>

  <!-- ---------- LANDING: choose how to log in ---------- -->
  <section id="screen-choose" class="screen d-none">
    <div class="auth-wrap">
      <div class="card auth-card choose-card">
        <div class="card-body p-4 p-md-5 text-center">
          <button class="btn btn-link p-0 mb-3 link-brand text-decoration-none d-block text-start" data-action="go-screen" data-id="welcome">
            <i class="bi bi-arrow-left"></i> Back
          </button>
          <img src="logo-stacked.png?v=2" alt="KitaKita" class="logo-auth" width="279" height="224">
          <h1 class="h3 fw-bold">Welcome to KitaKita</h1>
          <p class="text-muted mb-4">How would you like to continue?</p>
          <div class="d-grid gap-3">
            <button class="choose-btn" data-action="go-login" data-id="student">
              <i class="bi bi-mortarboard"></i>
              <span><strong>Log in as Job Seeker</strong><small>Students looking for part-time work</small></span>
              <i class="bi bi-chevron-right ms-auto"></i>
            </button>
            <button class="choose-btn" data-action="go-login" data-id="employer">
              <i class="bi bi-briefcase"></i>
              <span><strong>Log in as Employer</strong><small>Businesses, households and organizations</small></span>
              <i class="bi bi-chevron-right ms-auto"></i>
            </button>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- ---------- LOGIN ---------- -->
  <section id="screen-login" class="screen d-none">
    <div class="auth-wrap">
      <div class="card auth-card">
        <div class="card-body p-4 p-md-5">
          <button class="btn btn-link p-0 mb-3 link-brand text-decoration-none" data-action="go-screen" data-id="choose">
            <i class="bi bi-arrow-left"></i> Back
          </button>
          <img src="logo-stacked.png?v=2" alt="KitaKita" class="logo-auth" width="279" height="224">
          <h1 class="h3 fw-bold" id="loginTitle">Job seeker log in</h1>
          <p class="text-muted mb-4" id="loginSubtitle">Welcome back! Log in to browse jobs.</p>

          <form id="loginForm" class="needs-validation" novalidate>
            <div class="mb-3">
              <label for="loginEmail" class="form-label">Email<span class="req" aria-hidden="true">*</span></label>
              <input type="email" class="form-control" id="loginEmail" placeholder="you@example.com" required autocomplete="email">
              <div class="invalid-feedback">Please enter a valid email.</div>
            </div>
            <div class="mb-2">
              <label for="loginPassword" class="form-label">Password<span class="req" aria-hidden="true">*</span></label>
              <div class="input-group has-validation">
                <input type="password" class="form-control" id="loginPassword" required autocomplete="current-password">
                <button class="btn btn-outline-secondary" type="button" data-action="toggle-pass" data-id="loginPassword" aria-label="Show or hide password"><i class="bi bi-eye"></i></button>
                <div class="invalid-feedback">Please enter your password.</div>
              </div>
            </div>
            <div class="text-end mb-3 small"><button type="button" class="link-btn" data-action="go-forgot" id="forgotLink">Forgot password?</button></div>
            <div id="loginInfo" class="alert alert-success py-2 d-none" role="status"></div>
            <div id="loginError" class="alert alert-danger py-2 d-none" role="alert"></div>
            <button type="submit" class="btn btn-brand w-100 btn-lg">Log in</button>
          </form>

          <p class="text-center mt-4 mb-0 small">
            No account yet? <button type="button" class="link-btn" data-action="go-register" id="loginCreateLink">Create a job seeker account</button>
          </p>
        </div>
      </div>
    </div>
  </section>

  <!-- ---------- CREATE ACCOUNT ---------- -->
  <section id="screen-register" class="screen d-none">
    <div class="auth-wrap">
      <div class="card auth-card">
        <div class="card-body p-4 p-md-5">
          <button class="btn btn-link p-0 mb-3 link-brand text-decoration-none" data-action="go-screen" data-id="login">
            <i class="bi bi-arrow-left"></i> Back to log in
          </button>
          <img src="logo-stacked.png?v=2" alt="KitaKita" class="logo-auth" width="279" height="224">
          <h1 class="h3 fw-bold" id="registerTitle">Create a job seeker account</h1>
          <p class="text-muted mb-4" id="registerSubtitle">For students who want part-time work.</p>

          <form id="registerForm" class="needs-validation" novalidate>
            <p class="form-note">Fields marked with an asterisk (<span class="req">*</span>) are required.</p>
            <!-- Job seeker only -->
            <fieldset id="regStudentFields">
              <div class="mb-3">
                <label for="regName" class="form-label">Full name<span class="req" aria-hidden="true">*</span></label>
                <input type="text" class="form-control" id="regName" required minlength="3" autocomplete="name">
                <div class="invalid-feedback">Please enter your full name.</div>
              </div>
              <div class="row g-3 mb-3">
                <div class="col-sm-6">
                  <label for="regSchool" class="form-label">School<span class="req" aria-hidden="true">*</span></label>
                  <input type="text" class="form-control" id="regSchool" required>
                  <div class="invalid-feedback">Required.</div>
                </div>
                <div class="col-sm-6">
                  <label for="regCourse" class="form-label">Course &amp; year<span class="req" aria-hidden="true">*</span></label>
                  <input type="text" class="form-control" id="regCourse" placeholder="e.g. BSCS - 3A" required>
                  <div class="invalid-feedback">Required.</div>
                </div>
              </div>
            </fieldset>

            <!-- Employer only -->
            <fieldset id="regEmployerFields" class="d-none" disabled>
              <div class="mb-3">
                <label for="regBizName" class="form-label">Business / employer name<span class="req" aria-hidden="true">*</span></label>
                <input type="text" class="form-control" id="regBizName" required minlength="3" autocomplete="organization">
                <div class="invalid-feedback">Please enter your business name.</div>
              </div>
              <div class="mb-3">
                <label for="regBio" class="form-label">Short description<span class="req" aria-hidden="true">*</span> <span class="text-muted small">(shown to job seekers)</span></label>
                <textarea class="form-control" id="regBio" rows="3" maxlength="500" minlength="10" placeholder="Tell students who you are and what your business does." required></textarea>
                <div class="invalid-feedback">Please add a short description (at least 10 characters).</div>
              </div>
            </fieldset>

            <div class="mb-3">
              <label for="regEmail" class="form-label">Email<span class="req" aria-hidden="true">*</span></label>
              <input type="email" class="form-control" id="regEmail" required maxlength="150" autocomplete="email" aria-describedby="regEmailHelp regEmailFeedback">
              <div class="invalid-feedback" id="regEmailFeedback">Please enter a valid email address.</div>
              <div class="form-text" id="regEmailHelp">Use an email you really own.</div>
            </div>
            <div class="mb-3">
              <label for="regMobile" class="form-label">Mobile number<span class="req" aria-hidden="true">*</span></label>
              <div class="input-group has-validation">
                <span class="input-group-text"><i class="bi bi-phone"></i></span>
                <input type="tel" class="form-control" id="regMobile" placeholder="09XX XXX XXXX" required inputmode="tel" autocomplete="tel" maxlength="20" aria-describedby="regMobileHelp regMobileFeedback">
                <div class="invalid-feedback" id="regMobileFeedback">Please enter a valid Philippine mobile number (e.g. 0917 123 4567).</div>
              </div>
              <div class="form-text" id="regMobileHelp">A Philippine mobile number. Each number can be used by one account only.</div>
            </div>
            <div class="row g-3 mb-3">
              <div class="col-sm-6">
                <label for="regPassword" class="form-label">Password<span class="req" aria-hidden="true">*</span></label>
                <div class="input-group has-validation">
                  <input type="password" class="form-control" id="regPassword" required minlength="8" pattern="(?=.*[A-Za-z])(?=.*[0-9]).{8,}" autocomplete="new-password">
                  <button class="btn btn-outline-secondary" type="button" data-action="toggle-pass" data-id="regPassword" aria-label="Show or hide password"><i class="bi bi-eye"></i></button>
                  <div class="invalid-feedback">Use at least 8 characters with at least one letter and one number (example: kitakita2026).</div>
                </div>
              </div>
              <div class="col-sm-6">
                <label for="regConfirm" class="form-label">Confirm password<span class="req" aria-hidden="true">*</span></label>
                <div class="input-group has-validation">
                  <input type="password" class="form-control" id="regConfirm" required autocomplete="new-password">
                  <button class="btn btn-outline-secondary" type="button" data-action="toggle-pass" data-id="regConfirm" aria-label="Show or hide password"><i class="bi bi-eye"></i></button>
                  <div class="invalid-feedback">This does not match the password.</div>
                </div>
              </div>
            </div>

            <div id="registerNote" class="alert alert-info py-2 small d-none">
              Employers are reviewed by an admin before they can post jobs.
            </div>
            <div id="registerError" class="alert alert-danger py-2 d-none" role="alert"></div>
            <button type="submit" class="btn btn-brand w-100 btn-lg">Create account</button>
          </form>
        </div>
      </div>
    </div>
  </section>

  <!-- ---------- VERIFY MOBILE NUMBER (SMS OTP) ---------- -->
  <section id="screen-otp" class="screen d-none">
    <div class="auth-wrap">
      <div class="card auth-card">
        <div class="card-body p-4 p-md-5">
          <button class="btn btn-link p-0 mb-3 link-brand text-decoration-none" data-action="otp-cancel">
            <i class="bi bi-arrow-left"></i> Back to log in
          </button>
          <img src="logo-stacked.png?v=2" alt="KitaKita" class="logo-auth" width="279" height="224">
          <h1 class="h3 fw-bold" id="otpTitle">Verify your mobile number</h1>

          <div id="otpHasMobile">
            <p class="text-muted mb-4">Enter the 6-digit code we sent <span id="otpVia">by SMS</span> to <strong class="text-nowrap" id="otpMasked"></strong>.<span id="otpSpamHint" class="d-none"> Not in your inbox? Check <strong>Spam</strong>.</span></p>

            <form id="otpForm" novalidate>
              <label for="otpCode" class="form-label">Verification code<span class="req" aria-hidden="true">*</span></label>
              <input type="text" class="form-control form-control-lg otp-input" id="otpCode" inputmode="numeric" autocomplete="one-time-code"
                     pattern="[0-9]{6}" maxlength="6" placeholder="------" required aria-describedby="otpTimer otpFeedback">
              <div class="invalid-feedback" id="otpFeedback">Enter all 6 digits.</div>
              <div class="d-flex justify-content-between small mt-2" aria-live="polite">
                <span id="otpTimer" class="text-muted"></span>
                <span id="otpAttempts" class="text-muted"></span>
              </div>

              <div id="otpError" class="alert alert-danger py-2 mt-3 d-none" role="alert"></div>
              <div id="otpInfo" class="alert alert-success py-2 mt-3 d-none" role="status"></div>

              <button type="submit" class="btn btn-brand w-100 btn-lg mt-3" id="otpVerifyBtn">Verify OTP</button>
              <button type="button" class="btn btn-outline-brand w-100 mt-2" id="otpResendBtn">Resend OTP</button>
            </form>

            <p class="text-center small mt-4 mb-0">
              <span id="otpWrongText">Wrong number?</span> <button type="button" class="link-btn" data-action="otp-show-change" id="otpChangeLink">Change mobile number</button>
            </p>
          </div>

          <p class="text-muted mb-3 d-none" id="otpNoMobile">Your account doesn't have a mobile number yet. Add one to receive your verification code.</p>

          <form id="otpChangeForm" class="d-none mt-3" novalidate>
            <label for="otpNewMobile" class="form-label" id="otpNewLabel">Correct mobile number<span class="req" aria-hidden="true">*</span></label>
            <div class="input-group has-validation">
              <span class="input-group-text"><i class="bi bi-phone" id="otpNewIcon"></i></span>
              <input type="tel" class="form-control" id="otpNewMobile" placeholder="09XX XXX XXXX" required inputmode="tel" autocomplete="tel" maxlength="20" aria-describedby="otpNewMobileFeedback">
              <div class="invalid-feedback" id="otpNewMobileFeedback">Please enter a valid Philippine mobile number (e.g. 0917 123 4567).</div>
            </div>
            <div class="form-text" id="otpNewHelp">Any code sent to the old number will stop working.</div>
            <div id="otpChangeError" class="alert alert-danger py-2 mt-3 d-none" role="alert"></div>
            <div class="d-flex gap-2 mt-3">
              <button type="submit" class="btn btn-brand flex-grow-1">Save &amp; send code</button>
              <button type="button" class="btn btn-outline-secondary" data-action="otp-hide-change" id="otpChangeCancel">Cancel</button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </section>

  <!-- ---------- FORGOT PASSWORD: 1. e-mail  2. verification code (sent to that e-mail)  3. new password ---------- -->
  <section id="screen-forgot" class="screen d-none">
    <div class="auth-wrap">
      <div class="card auth-card">
        <div class="card-body p-4 p-md-5">
          <button class="btn btn-link p-0 mb-3 link-brand text-decoration-none" data-action="go-screen" data-id="login">
            <i class="bi bi-arrow-left"></i> Back to log in
          </button>
          <img src="logo-stacked.png?v=2" alt="KitaKita" class="logo-auth" width="279" height="224">
          <h1 class="h3 fw-bold" id="forgotTitle">Forgot password</h1>
          <ol class="step-dots" id="forgotSteps" aria-label="Password reset steps">
            <li data-step="1">Email</li><li data-step="2">Code</li><li data-step="3">New password</li>
          </ol>

          <!-- step 1 -->
          <form id="forgotForm" novalidate>
            <p class="text-muted">Enter the email of your account. We will send a 6-digit verification code to it.</p>
            <label for="forgotEmail" class="form-label">Email<span class="req" aria-hidden="true">*</span></label>
            <input type="email" class="form-control" id="forgotEmail" required autocomplete="email">
            <div id="forgotError" class="alert alert-danger py-2 mt-3 d-none" role="alert"></div>
            <button type="submit" class="btn btn-brand w-100 btn-lg mt-3">Send verification code</button>
          </form>

          <!-- step 2 -->
          <form id="resetCodeForm" class="d-none" novalidate>
            <p class="text-muted">We sent a 6-digit verification code to <strong id="resetMasked"></strong>. Enter it below. Check your Spam folder if you do not see it.</p>
            <label for="resetCode" class="form-label">Verification code<span class="req" aria-hidden="true">*</span></label>
            <input type="text" class="form-control form-control-lg otp-input" id="resetCode" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="------" required>
            <div class="small text-muted mt-2" id="resetTimer" aria-live="polite"></div>
            <div id="resetCodeError" class="alert alert-danger py-2 mt-3 d-none" role="alert"></div>
            <div id="resetInfo" class="alert alert-success py-2 mt-3 d-none" role="status"></div>
            <button type="submit" class="btn btn-brand w-100 btn-lg mt-3">Verify code</button>
            <button type="button" class="btn btn-outline-brand w-100 mt-2" id="resetResendBtn">Resend code</button>
          </form>

          <!-- step 3 -->
          <form id="resetForm" class="d-none" novalidate>
            <p class="text-muted"><i class="bi bi-check-circle-fill text-success"></i> Code accepted. Now choose a new password.</p>
            <div class="mb-3">
                <label for="resetPassword" class="form-label">New password<span class="req" aria-hidden="true">*</span></label>
                <div class="input-group has-validation">
                  <input type="password" class="form-control" id="resetPassword" minlength="8" required autocomplete="new-password">
                  <button class="btn btn-outline-secondary" type="button" data-action="toggle-pass" data-id="resetPassword" aria-label="Show or hide password"><i class="bi bi-eye"></i></button>
                </div>
                <div class="form-text">At least 8 characters, with a letter and a number.</div>
            </div>
            <div>
                <label for="resetConfirm" class="form-label">Confirm new password<span class="req" aria-hidden="true">*</span></label>
                <div class="input-group has-validation">
                  <input type="password" class="form-control" id="resetConfirm" required autocomplete="new-password">
                  <button class="btn btn-outline-secondary" type="button" data-action="toggle-pass" data-id="resetConfirm" aria-label="Show or hide password"><i class="bi bi-eye"></i></button>
                </div>
            </div>
            <div id="resetError" class="alert alert-danger py-2 mt-3 d-none" role="alert"></div>
            <button type="submit" class="btn btn-brand w-100 btn-lg mt-3">Save new password</button>
          </form>
        </div>
      </div>
    </div>
  </section>

  </main>

  <!-- Footer of the features page (script.js hides it on the other public screens) -->
  <footer class="py-4 small text-muted" id="publicFooter">
    <div class="container d-flex flex-wrap justify-content-between gap-2">
      <span>&copy; 2026 KitaKita &middot; Student gig platform</span>
      <span>Address data: Philippine Standard Geographic Code (PSA) &middot; Maps &copy; OpenStreetMap contributors</span>
    </div>
  </footer>
</div>


<!-- =====================================================================
     APP AREA: shown after logging in (student / employer / admin)
     ===================================================================== -->
<div id="appArea" class="d-none">

  <header class="navbar app-nav sticky-top">
    <div class="container-fluid px-3 px-lg-4">
      <span class="navbar-brand p-0 m-0"><img src="logo-horizontal.png?v=2" alt="KitaKita" class="logo-nav" width="265" height="88"></span>
      <div class="d-flex align-items-center gap-2 gap-sm-3">
        <div class="dropdown">
          <button class="btn btn-light position-relative bell-btn" id="bellBtn" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Notifications">
            <i class="bi bi-bell"></i>
            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill text-bg-danger d-none" id="bellCount"></span>
          </button>
          <div class="dropdown-menu dropdown-menu-end notif-menu p-0">
            <div class="px-3 py-2 border-bottom fw-semibold">Notifications</div>
            <div id="notifList" class="notif-list"></div>
          </div>
        </div>
        <div class="text-end d-none d-sm-block lh-sm">
          <div class="fw-semibold small" id="navUserName"></div>
          <span class="badge badge-soft" id="navUserRole"></span>
        </div>
        <span data-my-avatar="sm" class="d-none d-sm-inline"></span>
        <button class="btn btn-sm btn-outline-secondary d-none d-sm-inline-flex" data-action="logout"><i class="bi bi-box-arrow-right"></i> Log out</button>
        <!-- Hamburger button: visible on screens smaller than lg, placed on the right -->
        <button class="btn btn-light d-lg-none hamburger-btn" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebarDrawer" aria-controls="sidebarDrawer" aria-label="Open menu">
          <i class="bi bi-list fs-5"></i>
        </button>
      </div>
    </div>
  </header>

  <!-- Offcanvas sidebar drawer (mobile only, hidden on lg+) -->
  <div class="offcanvas offcanvas-end d-lg-none" tabindex="-1" id="sidebarDrawer" aria-label="Navigation menu">
    <div class="offcanvas-header border-bottom">
      <div class="d-flex align-items-center gap-2">
        <span data-my-avatar="sm" class="drawer-avatar"></span>
        <div class="lh-sm">
          <div class="fw-semibold small" data-drawer-name></div>
          <span class="badge badge-soft" data-drawer-role></span>
        </div>
      </div>
      <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close menu"></button>
    </div>
    <div class="offcanvas-body p-0">
      <nav class="drawer-nav d-none" data-drawer-nav="student" aria-label="Job seeker menu">
        <button class="drawer-link" data-action="go" data-id="student-jobs"><i class="bi bi-search"></i> Browse jobs</button>
        <button class="drawer-link" data-action="go" data-id="student-applications"><i class="bi bi-card-checklist"></i> My applications</button>
        <button class="drawer-link" data-action="go" data-id="student-shifts"><i class="bi bi-clock-history"></i> My shifts</button>
        <button class="drawer-link" data-action="go" data-id="messages"><i class="bi bi-chat-dots"></i> Messages <span class="badge rounded-pill text-bg-danger ms-auto d-none" data-msg-badge></span></button>
        <button class="drawer-link" data-action="go" data-id="availability"><i class="bi bi-calendar-week"></i> My availability</button>
        <button class="drawer-link" data-action="go" data-id="profile"><i class="bi bi-person-vcard"></i> My profile</button>
        <button class="drawer-link" data-action="go" data-id="announcements"><i class="bi bi-megaphone"></i> Announcements</button>
        <button class="drawer-link" data-action="go" data-id="standing"><i class="bi bi-shield-check"></i> Account standing</button>
      </nav>
      <nav class="drawer-nav d-none" data-drawer-nav="employer" aria-label="Employer menu">
        <button class="drawer-link" data-action="go" data-id="employer-dashboard"><i class="bi bi-speedometer2"></i> Dashboard</button>
        <button class="drawer-link" data-action="go" data-id="employer-post"><i class="bi bi-plus-circle"></i> Post a job</button>
        <button class="drawer-link" data-action="go" data-id="employer-jobs"><i class="bi bi-briefcase"></i> My postings</button>
        <button class="drawer-link" data-action="go" data-id="employer-applicants"><i class="bi bi-people"></i> Applicants</button>
        <button class="drawer-link" data-action="go" data-id="messages"><i class="bi bi-chat-dots"></i> Messages <span class="badge rounded-pill text-bg-danger ms-auto d-none" data-msg-badge></span></button>
        <button class="drawer-link" data-action="go" data-id="profile"><i class="bi bi-shop"></i> Business profile</button>
        <button class="drawer-link" data-action="go" data-id="announcements"><i class="bi bi-megaphone"></i> Announcements</button>
        <button class="drawer-link" data-action="go" data-id="standing"><i class="bi bi-shield-check"></i> Account standing</button>
      </nav>
      <nav class="drawer-nav d-none" data-drawer-nav="admin" aria-label="Admin menu">
        <button class="drawer-link" data-action="go" data-id="admin-dashboard"><i class="bi bi-speedometer2"></i> Dashboard</button>
        <button class="drawer-link" data-action="go" data-id="admin-verifications"><i class="bi bi-patch-check"></i> Verifications <span class="badge rounded-pill text-bg-warning ms-auto d-none" data-drawer-badge-verify></span></button>
        <button class="drawer-link" data-action="go" data-id="admin-reports"><i class="bi bi-flag"></i> Reports <span class="badge rounded-pill text-bg-danger ms-auto d-none" data-drawer-badge-reports></span></button>
        <button class="drawer-link" data-action="go" data-id="admin-users"><i class="bi bi-people"></i> Users</button>
        <button class="drawer-link" data-action="go" data-id="admin-applications"><i class="bi bi-card-checklist"></i> Applications</button>
        <button class="drawer-link" data-action="go" data-id="admin-jobs"><i class="bi bi-clipboard-check"></i> Job posts</button>
        <button class="drawer-link" data-action="go" data-id="admin-discipline"><i class="bi bi-shield-exclamation"></i> Discipline <span class="badge rounded-pill text-bg-danger ms-auto d-none" data-drawer-badge-appeal></span></button>
        <button class="drawer-link" data-action="go" data-id="admin-announcements"><i class="bi bi-megaphone"></i> Announcements</button>
        <button class="drawer-link" data-action="go" data-id="admin-activity"><i class="bi bi-journal-text"></i> Activity log</button>
        <button class="drawer-link" data-action="go" data-id="account"><i class="bi bi-person-gear"></i> My account</button>
      </nav>
      <!-- Log out (visible in drawer on small screens where navbar logout is hidden) -->
      <div class="d-sm-none border-top mt-2 pt-2 px-2">
        <button class="drawer-link text-danger w-100" data-action="logout"><i class="bi bi-box-arrow-right"></i> Log out</button>
      </div>
    </div>
  </div>

  <div class="container-fluid app-body px-3 px-lg-4">
    <div class="row g-4">

      <!-- Desktop sidebar (hidden on mobile, shown on lg+) -->
      <aside class="col-lg-3 col-xl-2 d-none d-lg-block">
        <div class="side-wrap">
          <nav class="side-nav d-none" data-role-nav="student" aria-label="Job seeker menu">
            <button class="side-link" data-action="go" data-id="student-jobs"><i class="bi bi-search"></i> Browse jobs</button>
            <button class="side-link" data-action="go" data-id="student-applications"><i class="bi bi-card-checklist"></i> My applications</button>
            <button class="side-link" data-action="go" data-id="student-shifts"><i class="bi bi-clock-history"></i> My shifts</button>
            <button class="side-link" data-action="go" data-id="messages"><i class="bi bi-chat-dots"></i> Messages <span class="badge rounded-pill text-bg-danger ms-auto d-none" data-msg-badge></span></button>
            <button class="side-link" data-action="go" data-id="availability"><i class="bi bi-calendar-week"></i> My availability</button>
            <button class="side-link" data-action="go" data-id="profile"><i class="bi bi-person-vcard"></i> My profile</button>
            <button class="side-link" data-action="go" data-id="announcements"><i class="bi bi-megaphone"></i> Announcements</button>
            <button class="side-link" data-action="go" data-id="standing"><i class="bi bi-shield-check"></i> Account standing</button>
          </nav>
          <nav class="side-nav d-none" data-role-nav="employer" aria-label="Employer menu">
            <button class="side-link" data-action="go" data-id="employer-dashboard"><i class="bi bi-speedometer2"></i> Dashboard</button>
            <button class="side-link" data-action="go" data-id="employer-post"><i class="bi bi-plus-circle"></i> Post a job</button>
            <button class="side-link" data-action="go" data-id="employer-jobs"><i class="bi bi-briefcase"></i> My postings</button>
            <button class="side-link" data-action="go" data-id="employer-applicants"><i class="bi bi-people"></i> Applicants</button>
            <button class="side-link" data-action="go" data-id="messages"><i class="bi bi-chat-dots"></i> Messages <span class="badge rounded-pill text-bg-danger ms-auto d-none" data-msg-badge></span></button>
            <button class="side-link" data-action="go" data-id="profile"><i class="bi bi-shop"></i> Business profile</button>
            <button class="side-link" data-action="go" data-id="announcements"><i class="bi bi-megaphone"></i> Announcements</button>
            <button class="side-link" data-action="go" data-id="standing"><i class="bi bi-shield-check"></i> Account standing</button>
          </nav>
          <nav class="side-nav d-none" data-role-nav="admin" aria-label="Admin menu">
            <button class="side-link" data-action="go" data-id="admin-dashboard"><i class="bi bi-speedometer2"></i> Dashboard</button>
            <button class="side-link" data-action="go" data-id="admin-verifications"><i class="bi bi-patch-check"></i> Verifications <span class="badge rounded-pill text-bg-warning ms-auto d-none" id="navBadgeVerify"></span></button>
            <button class="side-link" data-action="go" data-id="admin-reports"><i class="bi bi-flag"></i> Reports <span class="badge rounded-pill text-bg-danger ms-auto d-none" id="navBadgeReports"></span></button>
            <button class="side-link" data-action="go" data-id="admin-users"><i class="bi bi-people"></i> Users</button>
            <button class="side-link" data-action="go" data-id="admin-applications"><i class="bi bi-card-checklist"></i> Applications</button>
            <button class="side-link" data-action="go" data-id="admin-jobs"><i class="bi bi-clipboard-check"></i> Job posts</button>
            <button class="side-link" data-action="go" data-id="admin-discipline"><i class="bi bi-shield-exclamation"></i> Discipline <span class="badge rounded-pill text-bg-danger ms-auto d-none" id="appealBadge"></span></button>
            <button class="side-link" data-action="go" data-id="admin-announcements"><i class="bi bi-megaphone"></i> Announcements</button>
            <button class="side-link" data-action="go" data-id="admin-activity"><i class="bi bi-journal-text"></i> Activity log</button>
            <button class="side-link" data-action="go" data-id="account"><i class="bi bi-person-gear"></i> My account</button>
          </nav>
        </div>
      </aside>

      <!-- Main content -->
      <main class="col-lg-9 col-xl-10 pb-5" id="appMain" tabindex="-1" hidden>

        <!-- ================= STUDENT ================= -->
        <section class="view d-none" id="view-student-jobs">
          <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
            <div>
              <h1 class="h3 fw-bold mb-1">Browse jobs</h1>
              <p class="text-muted mb-0">Short-term work from verified employers.</p>
            </div>
            <div class="pending-chip" id="pendingCounter"></div>
          </div>

          <div class="card filter-card mb-4">
            <div class="card-body">
              <div class="row g-2">
                <div class="col-md-4">
                  <label class="visually-hidden" for="fSearch">Search jobs or employers</label>
                  <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="search" class="form-control" id="fSearch" placeholder="Search jobs or employers">
                    <span class="input-group-text d-none" id="jobSearchSpin" role="status"><span class="spinner-border spinner-border-sm"></span><span class="visually-hidden">Searching</span></span>
                  </div>
                </div>
                <div class="col-sm-6 col-md-3">
                  <select class="form-select" id="fCategory" aria-label="Category"></select>
                </div>
                <div class="col-sm-6 col-md-3">
                  <select class="form-select" id="fProvince" aria-label="Location"><option value="">All locations</option></select>
                </div>
                <div class="col-md-2">
                  <select class="form-select" id="fSort" aria-label="Sort">
                    <option value="newest">Newest first</option>
                    <option value="pay">Highest pay</option>
                    <option value="nearest">Nearest to me</option>
                  </select>
                </div>
              </div>
            </div>
          </div>
          <div id="studentBanner"></div>

          <div class="small text-muted mb-2" id="jobCount" aria-live="polite"></div>
          <div class="row g-3" id="jobList"></div>
        </section>

        <section class="view d-none" id="view-student-applications">
          <h1 class="h3 fw-bold mb-1">My applications</h1>
          <p class="text-muted">You can have up to 2 pending applications at a time.</p>
          <div id="applicationList"></div>
        </section>

        <!-- ================= MY SHIFTS (job seeker shift monitoring) ================= -->
        <section class="view d-none" id="view-student-shifts">
          <h1 class="h3 fw-bold mb-1">My shifts</h1>
          <p class="text-muted">Track your active and completed shifts.</p>
          <div id="shiftList"></div>
        </section>

        <!-- ================= PROFILE (job seeker + employer; also the first-time setup) ================= -->
        <section class="view d-none" id="view-profile">
          <div class="profile-head">
            <div class="avatar-edit">
              <span data-my-avatar="lg"></span>
              <label class="avatar-cam" title="Change profile picture">
                <i class="bi bi-camera-fill"></i><span class="visually-hidden">Change profile picture</span>
                <input type="file" class="avatar-input visually-hidden" accept="image/jpeg,image/png">
              </label>
            </div>
            <div class="profile-head-text">
              <div class="small fw-bold text-brand text-uppercase" data-profile-kind>My profile</div>
              <h1 class="h3 fw-bold mb-1" id="profileTitle">My profile</h1>
              <p class="text-muted mb-0" id="profileSubtitle">Employers see this when you apply.</p>
              <div class="small mt-1">
                <label class="avatar-pick link-brand fw-semibold">Change photo<input type="file" class="avatar-input visually-hidden" accept="image/jpeg,image/png"></label>
                <button type="button" class="btn btn-link btn-sm p-0 ms-2 text-danger d-none" data-action="remove-avatar" data-avatar-remove>Remove photo</button>
                <span class="text-muted ms-2">JPG or PNG, up to 5 MB</span>
              </div>
            </div>
          </div>
          <div id="profileBanner"></div>
          <div class="row g-4">
            <div class="col-xl-8">
              <form id="profileForm" class="card needs-validation" novalidate>
                <div class="card-body p-4">
                  <p class="form-note">Fields marked with an asterisk (<span class="req">*</span>) are required.</p>
                  <!-- job seeker -->
                  <fieldset id="pfStudent" class="d-none">
                    <div class="row g-3">
                      <div class="col-md-6">
                        <label class="form-label" for="pfName">Full name<span class="req" aria-hidden="true">*</span></label>
                        <input type="text" class="form-control" id="pfName" required minlength="3">
                        <div class="invalid-feedback">Required.</div>
                      </div>
                      <div class="col-md-6">
                        <label class="form-label" for="pfBirth">Birth date<span class="req" aria-hidden="true">*</span> <span class="text-muted small" id="pfAge"></span></label>
                        <input type="date" class="form-control" id="pfBirth" required>
                        <div class="invalid-feedback">Please enter your birth date (15 years old or older).</div>
                      </div>
                      <div class="col-md-6">
                        <label class="form-label" for="pfSchool">School<span class="req" aria-hidden="true">*</span></label>
                        <input type="text" class="form-control" id="pfSchool" required>
                        <div class="invalid-feedback">Required.</div>
                      </div>
                      <div class="col-md-6">
                        <label class="form-label" for="pfCourse">Course &amp; year<span class="req" aria-hidden="true">*</span></label>
                        <input type="text" class="form-control" id="pfCourse" required>
                        <div class="invalid-feedback">Required.</div>
                      </div>
                      <div class="col-md-6">
                        <label class="form-label" for="pfIdNumber">School ID number</label>
                        <input type="text" class="form-control" id="pfIdNumber" maxlength="40" autocomplete="off" pattern="[A-Za-z0-9 \-]{4,40}">
                        <div class="form-text" id="pfIdNumberHelp">One person, one account. Only the last 4 characters are kept visible.</div>
                        <div class="invalid-feedback">Enter the ID number (4 or more letters or numbers).</div>
                      </div>
                      <div class="col-12">
                        <label class="form-label" for="pfBio">Short background<span class="req" aria-hidden="true">*</span></label>
                        <textarea class="form-control" id="pfBio" rows="3" minlength="10" maxlength="1000" required placeholder="Introduce yourself: your year level, what you are good at, and the kind of work you like."></textarea>
                        <div class="invalid-feedback">At least 10 characters.</div>
                      </div>
                      <div class="col-12">
                        <label class="form-label" for="pfSkills">Skills<span class="req" aria-hidden="true">*</span></label>
                        <input type="text" class="form-control" id="pfSkills" required placeholder="e.g. Excel, tutoring, Canva, customer service">
                        <div class="form-text">Separate skills with commas.</div>
                        <div class="invalid-feedback">Add at least one skill.</div>
                      </div>
                      <div class="col-12">
                        <label class="form-label" for="pfExperience">Experience<span class="req" aria-hidden="true">*</span></label>
                        <textarea class="form-control" id="pfExperience" rows="3" maxlength="1500" required placeholder="Part-time jobs, internships, organizations, volunteer work..."></textarea>
                        <div class="form-check mt-1">
                          <input class="form-check-input" type="checkbox" id="pfNoExp">
                          <label class="form-check-label small" for="pfNoExp">I don't have work experience yet</label>
                        </div>
                        <div class="invalid-feedback">Required.</div>
                      </div>
                    </div>
                  </fieldset>

                  <!-- employer -->
                  <fieldset id="pfEmployer" class="d-none">
                    <div class="row g-3">
                      <div class="col-md-6">
                        <label class="form-label" for="pfBizName">Business / employer name</label>
                        <input type="text" class="form-control" id="pfBizName" readonly>
                      </div>
                      <div class="col-md-6">
                        <label class="form-label" for="pfBizType">Type</label>
                        <select class="form-select" id="pfBizType">
                          <option value="small_business">Small business</option>
                          <option value="household">Household</option>
                          <option value="organization">Organization</option>
                          <option value="other">Other</option>
                        </select>
                      </div>
                      <div class="col-md-6">
                        <label class="form-label" for="pfContactPerson">Contact person<span class="req" aria-hidden="true">*</span></label>
                        <input type="text" class="form-control" id="pfContactPerson" required minlength="3" placeholder="Owner or manager's full name">
                        <div class="invalid-feedback">Required.</div>
                      </div>
                      <div class="col-md-6">
                        <label class="form-label" for="pfEmpIdNumber">Valid ID number (contact person)</label>
                        <input type="text" class="form-control" id="pfEmpIdNumber" maxlength="40" autocomplete="off" pattern="[A-Za-z0-9 \-]{4,40}">
                        <div class="form-text" id="pfEmpIdNumberHelp">One person, one account. Only the last 4 characters are kept visible.</div>
                        <div class="invalid-feedback">Enter the ID number (4 or more letters or numbers).</div>
                      </div>
                      <div class="col-md-6">
                        <label class="form-label" for="pfContact">Contact number<span class="req" aria-hidden="true">*</span></label>
                        <input type="tel" class="form-control" id="pfContact" required pattern="[0-9 +\-]{7,20}">
                        <div class="invalid-feedback">Please enter a contact number.</div>
                      </div>
                      <div class="col-12">
                        <label class="form-label" for="pfBizBio">Business description<span class="req" aria-hidden="true">*</span></label>
                        <textarea class="form-control" id="pfBizBio" rows="3" minlength="10" maxlength="500" required></textarea>
                        <div class="invalid-feedback">At least 10 characters.</div>
                      </div>
                      <div class="col-12">
                        <label class="form-label mb-2">Business address</label>
                        <div id="pfAddress"></div>
                      </div>
                    </div>
                  </fieldset>

                  <div id="profileError" class="alert alert-danger py-2 mt-3 d-none" role="alert"></div>
                  <button type="submit" class="btn btn-brand mt-4"><i class="bi bi-check2 me-1"></i> Save profile</button>
                </div>
              </form>
            </div>

            <div class="col-xl-4">
              <div class="card mb-4">
                <div class="card-body">
                  <h2 class="h6 fw-bold mb-1">Credentials</h2>
                  <p class="small text-muted" id="docHelp">JPG, PNG or PDF, up to 5 MB. Only you, the admin, and employers you apply to can see them.</p>
                  <div id="docList"></div>
                </div>
              </div>
              <div class="card">
                <div class="card-body">
                  <h2 class="h6 fw-bold">Verification</h2>
                  <div id="verifyStatusBox"></div>
                </div>
              </div>
              <div class="card mt-4">
                <div class="card-body">
                  <h2 class="h6 fw-bold">Password</h2>
                  <p class="small text-muted">To change it, we first e-mail a 6-digit verification code to you.</p>
                  <button type="button" class="btn btn-outline-brand btn-sm" data-action="change-password"><i class="bi bi-key"></i> Change password</button>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- ================= EMPLOYER ================= -->
        <section class="view d-none" id="view-employer-dashboard">
          <h1 class="h3 fw-bold mb-1">Dashboard</h1>
          <p class="text-muted">Overview of your postings and applicants.</p>
          <div id="verifyBanner"></div>
          <div class="row g-3 mb-4" id="empStats"></div>
          <div class="card">
            <div class="card-body">
              <h2 class="h6 fw-bold mb-3">Applicants waiting for your answer</h2>
              <div id="empRecent"></div>
            </div>
          </div>
        </section>

        <section class="view d-none" id="view-employer-post">
          <h1 class="h3 fw-bold mb-1">Post a job</h1>
          <p class="text-muted">Be clear about pay and schedule. Once you accept a student, these terms are locked.</p>
          <div id="postBlocked"></div>
          <div class="card">
            <div class="card-body p-4">
              <form id="postJobForm" class="needs-validation" novalidate>
                <p class="form-note">Fields marked with an asterisk (<span class="req">*</span>) are required.</p>
                <fieldset id="postJobFields">
                  <div class="row g-3">
                    <div class="col-md-8">
                      <label class="form-label" for="pjTitle">Job title<span class="req" aria-hidden="true">*</span></label>
                      <input type="text" class="form-control" id="pjTitle" required minlength="4" maxlength="60">
                      <div class="invalid-feedback">Please enter a job title.</div>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label" for="pjCategory">Category<span class="req" aria-hidden="true">*</span></label>
                      <select class="form-select" id="pjCategory" required></select>
                    </div>
                    <div class="col-12">
                      <label class="form-label" for="pjDescription">Description<span class="req" aria-hidden="true">*</span></label>
                      <textarea class="form-control" id="pjDescription" rows="4" required minlength="20" maxlength="2000" placeholder="What will the student do?"></textarea>
                      <div class="invalid-feedback">Please describe the job (at least 20 characters).</div>
                    </div>
                    <div class="col-12">
                      <label class="form-label" for="pjRequirements">Requirements <span class="text-muted small">(optional)</span></label>
                      <textarea class="form-control" id="pjRequirements" rows="2" maxlength="1000" placeholder="e.g. Must know basic Excel; bring a valid school ID"></textarea>
                    </div>
                    <div class="col-sm-6 col-md-3">
                      <label class="form-label" for="pjPay">Pay (&#8369;)<span class="req" aria-hidden="true">*</span></label>
                      <input type="number" class="form-control" id="pjPay" min="1" required>
                      <div class="invalid-feedback">Enter the pay amount.</div>
                    </div>
                    <div class="col-sm-6 col-md-3">
                      <label class="form-label" for="pjPayType">Pay type</label>
                      <select class="form-select" id="pjPayType">
                        <option value="day">Per day</option>
                        <option value="hour">Per hour</option>
                        <option value="fixed">One-time</option>
                      </select>
                    </div>
                    <div class="col-sm-6 col-md-3">
                      <label class="form-label" for="pjSlots">Slots<span class="req" aria-hidden="true">*</span></label>
                      <input type="number" class="form-control" id="pjSlots" min="1" max="20" value="1" required>
                    </div>
                    <div class="col-sm-6 col-md-3">
                      <label class="form-label" for="pjLocationType">Work type</label>
                      <select class="form-select" id="pjLocationType">
                        <option value="On-site">On-site</option>
                        <option value="Remote">Remote</option>
                        <option value="Off-site">Off-site (admin may review)</option>
                      </select>
                    </div>
                    <div class="col-12" id="pjAddressWrap">
                      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <label class="form-label mb-0">Job location</label>
                        <button type="button" class="btn btn-sm btn-outline-brand" data-action="use-business-address"><i class="bi bi-shop me-1"></i> Use my business address</button>
                      </div>
                      <div id="pjAddress"></div>
                    </div>
                    <div class="col-12 d-none" id="pjRemoteNote">
                      <div class="alert alert-info small mb-0"><i class="bi bi-wifi me-1"></i> Remote job: no address is needed. Students work from home.</div>
                    </div>
                    <div class="col-12">
                      <label class="form-label" for="pjSchedule">Schedule<span class="req" aria-hidden="true">*</span></label>
                      <input type="text" class="form-control" id="pjSchedule" required placeholder="e.g. Sat-Sun, 8:00 AM - 2:00 PM">
                      <div class="invalid-feedback">Required.</div>
                    </div>
                    <div class="col-12">
                      <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="pjSafe" required>
                        <label class="form-check-label" for="pjSafe">I confirm this job is safe, legal, and does not require students to pay anything upfront.<span class="req" aria-hidden="true">*</span></label>
                        <div class="invalid-feedback">You must confirm before posting.</div>
                      </div>
                    </div>
                  </div>
                  <button type="submit" class="btn btn-brand mt-4"><i class="bi bi-send me-1"></i> Publish job</button>
                </fieldset>
              </form>
            </div>
          </div>
        </section>

        <section class="view d-none" id="view-employer-jobs">
          <h1 class="h3 fw-bold mb-3">My postings</h1>
          <div id="empJobList"></div>
        </section>

        <section class="view d-none" id="view-employer-applicants">
          <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
            <div>
              <h1 class="h3 fw-bold mb-1">Applicants</h1>
              <p class="text-muted mb-0">Accept or reject students who applied to your jobs.</p>
            </div>
            <select class="form-select w-auto" id="appJobFilter" aria-label="Filter by job"></select>
          </div>
          <div id="applicantList"></div>
        </section>

        <!-- ================= ADMIN ================= -->
        <section class="view d-none" id="view-admin-dashboard">
          <h1 class="h3 fw-bold mb-1">Admin dashboard</h1>
          <p class="text-muted">Keep the platform safe and trusted.</p>
          <div class="row g-3 mb-4" id="adminStats"></div>
          <div class="row g-3">
            <div class="col-lg-6">
              <div class="card h-100">
                <div class="card-body">
                  <h2 class="h6 fw-bold mb-3">Employers waiting for verification</h2>
                  <div id="adminPendingPreview"></div>
                </div>
              </div>
            </div>
            <div class="col-lg-6">
              <div class="card h-100">
                <div class="card-body">
                  <h2 class="h6 fw-bold mb-3">Open reports</h2>
                  <div id="adminReportPreview"></div>
                </div>
              </div>
            </div>
          </div>
        </section>

        <section class="view d-none" id="view-admin-verifications">
          <h1 class="h3 fw-bold mb-1">Verifications</h1>
          <p class="text-muted">Check each person's documents. Only verified job seekers can apply and only verified employers can post.</p>
          <h2 class="h5 fw-bold mt-4 mb-3"><i class="bi bi-mortarboard text-brand me-1"></i> Job seekers <span class="badge rounded-pill text-bg-warning" id="verifyStudentCount"></span></h2>
          <div id="verifyStudentList"></div>
          <h2 class="h5 fw-bold mt-4 mb-3"><i class="bi bi-shop text-brand me-1"></i> Employers <span class="badge rounded-pill text-bg-warning" id="verifyEmployerCount"></span></h2>
          <div id="verifyList"></div>
        </section>

        <section class="view d-none" id="view-admin-reports">
          <h1 class="h3 fw-bold mb-1">Reports</h1>
          <p class="text-muted">Review reports from students and decide what to do.</p>
          <div id="reportList"></div>
        </section>

        <section class="view d-none" id="view-admin-users">
          <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
            <h1 class="h3 fw-bold mb-0">Users</h1>
            <div class="d-flex gap-2">
              <label class="visually-hidden" for="uSearch">Search users by name or email</label>
              <input type="search" class="form-control" id="uSearch" placeholder="Search name or email">
              <label class="visually-hidden" for="uRole">Filter users by role</label>
              <select class="form-select w-auto" id="uRole">
                <option value="all">All roles</option>
                <option value="student">Job seekers</option>
                <option value="employer">Employers</option>
              </select>
            </div>
          </div>
          <div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr><th>Name</th><th>Role</th><th>Email</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody id="userTable"></tbody>
          </table></div></div>
        </section>

        <section class="view d-none" id="view-admin-applications">
          <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
            <div>
              <h1 class="h3 fw-bold mb-1">Applications</h1>
              <p class="text-muted mb-0">Every application on the platform.</p>
            </div>
            <select class="form-select w-auto" id="aaStatus" aria-label="Filter by status">
              <option value="">All statuses</option>
              <option value="pending">Pending</option>
              <option value="accepted">Accepted</option>
              <option value="completed">Completed</option>
              <option value="rejected">Not selected</option>
              <option value="withdrawn">Withdrawn</option>
            </select>
          </div>
          <div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr><th>Job seeker</th><th>Job</th><th>Employer</th><th>Applied</th><th>Status</th></tr></thead>
            <tbody id="adminAppTable"></tbody>
          </table></div></div>
        </section>

        <section class="view d-none" id="view-admin-jobs">
          <h1 class="h3 fw-bold mb-3">Job posts</h1>
          <div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr><th>Job</th><th>Employer</th><th>Work type</th><th>Status</th><th class="text-end">Action</th></tr></thead>
            <tbody id="adminJobTable"></tbody>
          </table></div></div>
        </section>

      
        <!-- ===== Admin profile: account details and Change password ===== -->
        <section class="view d-none" id="view-account">
          <div class="profile-head">
            <div class="avatar-edit">
              <span data-my-avatar="lg"></span>
              <label class="avatar-cam" title="Change profile picture">
                <i class="bi bi-camera-fill"></i><span class="visually-hidden">Change profile picture</span>
                <input type="file" class="avatar-input visually-hidden" accept="image/jpeg,image/png">
              </label>
            </div>
            <div class="profile-head-text">
              <div class="small fw-bold text-brand text-uppercase" >My account</div>
              <h1 class="h3 fw-bold mb-1" id="accountTitle">My account</h1>
              <p class="text-muted mb-0">Your admin account.</p>
              <div class="small mt-1">
                <label class="avatar-pick link-brand fw-semibold">Change photo<input type="file" class="avatar-input visually-hidden" accept="image/jpeg,image/png"></label>
                <button type="button" class="btn btn-link btn-sm p-0 ms-2 text-danger d-none" data-action="remove-avatar" data-avatar-remove>Remove photo</button>
                <span class="text-muted ms-2">JPG or PNG, up to 5 MB</span>
              </div>
            </div>
          </div>
          <div class="row g-4">
            <div class="col-xl-6">
              <div class="card">
                <div class="card-body">
                  <h2 class="h6 fw-bold">Account details</h2>
                  <dl class="info-list mb-0" id="accountInfo"></dl>
                </div>
              </div>
              <div class="card mt-4">
                <div class="card-body">
                  <h2 class="h6 fw-bold">Password</h2>
                  <p class="small text-muted">To change it, we first e-mail a 6-digit verification code to you.</p>
                  <button type="button" class="btn btn-outline-brand btn-sm" data-action="change-password"><i class="bi bi-key"></i> Change password</button>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- ===== Added features: messages, availability, announcements, account standing, admin tools ===== -->
        <section class="view d-none" id="view-messages">
          <h1 class="h3 fw-bold mb-1">Messages</h1>
          <p class="text-muted">Talk with the other side of an application. Only the two of you can read a conversation.</p>
          <div id="conversationList"></div>
        </section>

        <section class="view d-none" id="view-availability">
          <h1 class="h3 fw-bold mb-1">My availability</h1>
          <p class="text-muted">Tell employers which days and hours you can work. They see this on your profile.</p>
          <form class="card p-3 p-md-4" id="availabilityForm" novalidate>
            <div id="availabilityRows"></div>
            <div class="alert alert-danger d-none mt-3 mb-0" id="availabilityError" role="alert"></div>
            <div class="mt-3"><button class="btn btn-brand" type="submit"><i class="bi bi-check-lg"></i> Save availability</button></div>
          </form>
        </section>

        <section class="view d-none" id="view-announcements">
          <h1 class="h3 fw-bold mb-1">Announcements</h1>
          <p class="text-muted">News from the KitaKita admin team.</p>
          <div id="announcementList"></div>
        </section>

        <section class="view d-none" id="view-standing">
          <h1 class="h3 fw-bold mb-1">Account standing</h1>
          <p class="text-muted" id="standingIntro">Warnings and strikes on your account.</p>
          <div id="suspensionBox"></div>
          <div id="standingSummary"></div>
          <div id="standingList"></div>
        </section>

        <section class="view d-none" id="view-admin-discipline">
          <h1 class="h3 fw-bold mb-1">Warnings &amp; appeals</h1>
          <p class="text-muted">A warning is a notice. The third active strike suspends an account. Give a warning or strike from the Users page.</p>
          <h2 class="h5 fw-bold mt-4">Appeals</h2>
          <div id="appealList"></div>
          <h2 class="h5 fw-bold mt-4">Low-rating flags</h2>
          <p class="small text-muted">Opened automatically when someone's average rating drops below 2.5 after at least 3 ratings. Nothing happens to the account until you decide.</p>
          <div id="flagList"></div>
          <h2 class="h5 fw-bold mt-4">Warnings and strikes given</h2>
          <div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr><th>Person</th><th>Type</th><th>Reason</th><th>Given</th><th>Status</th><th></th></tr></thead>
            <tbody id="strikeTable"></tbody>
          </table></div></div>
        </section>

        <section class="view d-none" id="view-admin-announcements">
          <h1 class="h3 fw-bold mb-1">Announcements</h1>
          <p class="text-muted">Send a notice to every job seeker, every employer, or both.</p>
          <form class="card p-3 p-md-4 mb-4 needs-validation" id="announcementForm" novalidate>
            <div class="row g-3">
              <div class="col-md-8">
                <label class="form-label" for="annTitle">Title<span class="req" aria-hidden="true">*</span></label>
                <input type="text" class="form-control" id="annTitle" required minlength="3" maxlength="150">
                <div class="invalid-feedback">Write a title of 3 to 150 characters.</div>
              </div>
              <div class="col-md-4">
                <label class="form-label" for="annAudience">Send to</label>
                <select class="form-select" id="annAudience">
                  <option value="all">Everyone</option>
                  <option value="students">Job seekers only</option>
                  <option value="employers">Employers only</option>
                </select>
              </div>
              <div class="col-12">
                <label class="form-label" for="annBody">Message<span class="req" aria-hidden="true">*</span></label>
                <textarea class="form-control" id="annBody" rows="3" required minlength="3" maxlength="1000"></textarea>
                <div class="invalid-feedback">Write a message of 3 to 1,000 characters.</div>
              </div>
            </div>
            <div class="alert alert-danger d-none mt-3 mb-0" id="announcementError" role="alert"></div>
            <div class="mt-3"><button class="btn btn-brand" type="submit"><i class="bi bi-send"></i> Send announcement</button></div>
          </form>
          <div id="adminAnnouncementList"></div>
        </section>

        <section class="view d-none" id="view-admin-activity">
          <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
            <div>
              <h1 class="h3 fw-bold mb-1">Activity log</h1>
              <p class="text-muted mb-0">Log ins, lockouts, verification decisions, warnings, appeals and announcements.</p>
            </div>
            <input type="search" class="form-control w-auto" id="activitySearch" placeholder="Search the log" aria-label="Search the activity log">
          </div>
          <div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Details</th><th>IP address</th></tr></thead>
            <tbody id="activityTable"></tbody>
          </table></div></div>
        </section>
      </main>
    </div>
  </div>
</div>


<!-- =====================================================================
     MODALS + TOASTS
     ===================================================================== -->

<!-- Job details -->
<div class="modal fade" id="jobModal" tabindex="-1" aria-labelledby="jobModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title h5" id="jobModalTitle"></h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="jobModalBody"></div>
      <div class="modal-footer justify-content-between" id="jobModalFooter"></div>
    </div>
  </div>
</div>

<!-- Report a job -->
<div class="modal fade" id="reportModal" tabindex="-1" aria-labelledby="reportTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content needs-validation" id="reportForm" novalidate>
      <div class="modal-header">
        <h2 class="modal-title h5" id="reportTitle">Report this job</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="reportJobId">
        <input type="hidden" id="reportUserId">
        <div class="mb-3">
          <label class="form-label" for="reportReason">Reason<span class="req" aria-hidden="true">*</span></label>
          <select class="form-select" id="reportReason" required>
            <option value="">Choose a reason</option>
            <option data-for="job">Unsafe or hazardous work</option>
            <option data-for="job">Asked for payment or fees upfront</option>
            <option data-for="job">Pay or terms were changed</option>
            <option data-for="job">Scam or fake employer</option>
            <option data-for="person">Did not show up</option>
            <option data-for="person">Rude, unsafe or inappropriate behaviour</option>
            <option data-for="person">Fake identity or documents</option>
            <option>Other</option>
          </select>
          <div class="invalid-feedback">Please choose a reason.</div>
        </div>
        <div class="mb-0">
          <label class="form-label" for="reportDetails">Details <span class="text-muted small">(optional)</span></label>
          <textarea class="form-control" id="reportDetails" rows="3" maxlength="300"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-danger">Send report</button>
      </div>
    </form>
  </div>
</div>

<!-- Full profile of a person (applicant profile for employers; any user for admins) -->
<div class="modal fade" id="personModal" tabindex="-1" aria-labelledby="personModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title h5" id="personModalTitle"></h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="personModalBody"></div>
      <div class="modal-footer" id="personModalFooter"></div>
    </div>
  </div>
</div>

<!-- Reject with a reason (verification) -->
<div class="modal fade" id="noteModal" tabindex="-1" aria-labelledby="noteTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" id="noteForm" novalidate>
      <div class="modal-header">
        <h2 class="modal-title h5" id="noteTitle">Reject verification</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <label class="form-label" for="noteText">Reason <span class="text-muted small">(the user will see this)</span></label>
        <textarea class="form-control" id="noteText" rows="3" maxlength="255" placeholder="e.g. The COR is blurry. Please upload a clearer photo."></textarea>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-danger">Reject</button>
      </div>
    </form>
  </div>
</div>

<!-- Generic confirm -->
<div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmTitle" aria-describedby="confirmText" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content">
      <div class="modal-body p-4 text-center">
        <h2 class="visually-hidden" id="confirmTitle">Please confirm</h2>
        <i class="bi bi-exclamation-triangle fs-1 text-warning" aria-hidden="true"></i>
        <p class="mt-2 mb-4" id="confirmText"></p>
        <div class="d-flex gap-2 justify-content-center">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
          <button type="button" class="btn btn-danger" id="confirmYes">Confirm</button>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="toast-container position-fixed bottom-0 end-0 p-3" id="toastArea"></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<!-- Conversation (messages about one application) -->
<div class="modal fade" id="chatModal" tabindex="-1" aria-labelledby="chatTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <div>
          <h2 class="modal-title h5" id="chatTitle">Messages</h2>
          <div class="small text-muted" id="chatSub"></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body chat-body" id="chatBody"></div>
      <form class="modal-footer d-block" id="chatForm" novalidate>
        <div class="alert alert-danger d-none py-2" id="chatError" role="alert"></div>
        <div class="input-group">
          <label class="visually-hidden" for="chatInput">Your message</label>
          <input type="text" class="form-control" id="chatInput" maxlength="1000" placeholder="Write a message" autocomplete="off" required>
          <button class="btn btn-brand" type="submit"><i class="bi bi-send"></i> Send</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Change password: 1. e-mail a verification code  2. code + new password -->
<div class="modal fade" id="passwordModal" tabindex="-1" aria-hidden="true" aria-labelledby="passwordModalTitle">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title h5" id="passwordModalTitle">Change password</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div id="pwStepSend">
          <p>For your safety, we first send a <strong>6-digit verification code</strong> to <strong id="pwWhere">the e-mail of your account</strong>. You can set a new password only after you enter that code.</p>
          <div id="pwSendError" class="alert alert-danger py-2 d-none" role="alert"></div>
          <button type="button" class="btn btn-brand w-100" id="pwSendBtn"><i class="bi bi-envelope"></i> Send verification code</button>
        </div>
        <form id="pwForm" class="d-none" novalidate>
          <div id="pwInfo" class="alert alert-success py-2" role="status"></div>
          <label for="pwCode" class="form-label">Verification code<span class="req" aria-hidden="true">*</span></label>
          <input type="text" class="form-control form-control-lg otp-input" id="pwCode" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="------" required>
          <div class="small text-muted mt-2 mb-3" id="pwTimer" aria-live="polite"></div>
          <div class="mb-3">
                <label for="pwNew" class="form-label">New password<span class="req" aria-hidden="true">*</span></label>
                <div class="input-group has-validation">
                  <input type="password" class="form-control" id="pwNew" minlength="8" required autocomplete="new-password">
                  <button class="btn btn-outline-secondary" type="button" data-action="toggle-pass" data-id="pwNew" aria-label="Show or hide password"><i class="bi bi-eye"></i></button>
                </div>
                <div class="form-text">At least 8 characters, with a letter and a number.</div>
          </div>
          <div>
                <label for="pwConfirm" class="form-label">Confirm new password<span class="req" aria-hidden="true">*</span></label>
                <div class="input-group has-validation">
                  <input type="password" class="form-control" id="pwConfirm" required autocomplete="new-password">
                  <button class="btn btn-outline-secondary" type="button" data-action="toggle-pass" data-id="pwConfirm" aria-label="Show or hide password"><i class="bi bi-eye"></i></button>
                </div>
          </div>
          <div id="pwError" class="alert alert-danger py-2 mt-3 d-none" role="alert"></div>
          <button type="submit" class="btn btn-brand w-100 mt-3">Change password</button>
          <button type="button" class="btn btn-outline-brand w-100 mt-2" id="pwResendBtn">Resend code</button>
        </form>
      </div>
    </div>
  </div>
</div>

<!-- One reusable "write a reason" pop-up: warnings, strikes, appeals and their decisions -->
<div class="modal fade" id="reasonModal" tabindex="-1" aria-labelledby="reasonTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" id="reasonForm" novalidate>
      <div class="modal-header">
        <h2 class="modal-title h5" id="reasonTitle">Reason</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="small text-muted" id="reasonHelp"></p>
        <div class="mb-3 d-none" id="reasonKindWrap">
          <label class="form-label" for="reasonKind">Type</label>
          <select class="form-select" id="reasonKind">
            <option value="warning">Warning (a notice only)</option>
            <option value="strike">Strike (the third one suspends the account)</option>
          </select>
        </div>
        <label class="form-label" for="reasonText" id="reasonLabel">Reason<span class="req" aria-hidden="true">*</span></label>
        <textarea class="form-control" id="reasonText" rows="4" maxlength="1500" required></textarea>
        <div class="alert alert-danger d-none mt-3 mb-0" id="reasonError" role="alert"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-brand" id="reasonSubmit">Save</button>
      </div>
    </form>
  </div>
</div>

<!-- Document viewer (COR, IDs, permits) shown inside the app -->
<div id="docViewer" class="doc-viewer d-none" role="dialog" aria-modal="true" aria-labelledby="docViewerTitle">
  <div class="doc-viewer-bar">
    <button type="button" class="btn btn-light btn-sm" data-action="close-doc"><i class="bi bi-arrow-left"></i> Back</button>
    <strong id="docViewerTitle">Document</strong>
  </div>
  <div class="doc-viewer-body" id="docViewerBody"></div>
</div>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="script.js?v=<?= @filemtime(__DIR__ . '/../public/script.js') ?: 1 ?>"></script>
<script src="features.js?v=<?= @filemtime(__DIR__ . '/../public/features.js') ?: 1 ?>"></script>
</body>
</html>
