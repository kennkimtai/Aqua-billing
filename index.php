<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Water Data Entry & Billing — Home</title>
  <style>
    :root {
      --bg: #f6fbff;
      --card: #ffffff;
      --muted: #6b7280;
      --accent: #0ea5a9;
      --accent-2: #0369a1;
      --radius: 12px;
      --shadow: 0 6px 18px rgba(11,22,39,0.06);
      --max-w: 1000px;
    }

    * { box-sizing: border-box; }

    body {
      margin: 0;
      font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
      background: linear-gradient(180deg, #f6fbff 0%, #eef7fb 100%);
      color: #07203a;
    }

    .container {
      max-width: var(--max-w);
      margin: 0 auto;
      padding: 24px;
    }

    /* Header */
    .site-header {
      background: transparent;
      padding: 12px 0;
    }

    .header-inner {
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .brand {
      font-weight: 700;
      color: var(--accent-2);
      text-decoration: none;
      font-size: 1.25rem;
    }

    .main-nav a {
      margin-left: 18px;
      color: inherit;
      text-decoration: none;
      font-size: 0.95rem;
    }

    .main-nav a[aria-current="page"] {
      font-weight: 600;
    }

    /* Hero Section */
    .hero {
      padding: 36px 0;
      text-align: center;
    }

    .hero h1 {
      font-size: 2rem;
      margin: 6px 0;
    }

    .lead {
      color: var(--muted);
      max-width: 700px;
      margin: 0 auto 18px;
    }

    .cta-row {
      display: flex;
      gap: 12px;
      justify-content: center;
      margin-top: 18px;
    }

    .btn {
      display: inline-block;
      padding: 10px 16px;
      border-radius: 10px;
      background: var(--accent);
      color: white;
      text-decoration: none;
      font-weight: 600;
      border: none;
      cursor: pointer;
    }

    .btn:hover {
      filter: brightness(0.97);
    }

    .btn-ghost {
      background: transparent;
      color: var(--accent-2);
      border: 1px solid rgba(3,105,161,0.08);
    }

    /* Footer */
    .site-footer {
      padding: 18px 0;
      margin-top: 24px;
      border-top: 1px solid rgba(3,105,161,0.04);
    }

    .footer-inner {
      display: flex;
      justify-content: center;
    }

    .muted { color: var(--muted); }

    /* Contact Modal */
    .modal-backdrop {
      position: fixed;
      inset: 0;
      background: rgba(2,6,23,0.45);
      display: flex;
      align-items: center;
      justify-content: center;
      z-index: 1200;
    }

    .modal {
      width: 100%;
      max-width: 400px;
      background: #fff;
      border-radius: 14px;
      padding: 24px;
      box-shadow: 0 10px 40px rgba(2,6,23,0.18);
      text-align: center;
    }

    .modal h3 {
      margin-top: 0;
      color: var(--accent-2);
    }

    .contact-section {
      background: #f9fafa;
      border-radius: 10px;
      padding: 16px;
      margin-bottom: 16px;
    }

    .contact-label {
      font-size: 1rem;
      color: var(--accent-2);
      font-weight: 600;
      margin-bottom: 8px;
    }
    .contact-value {
      font-size: 1.1rem;
      color: #07203a;
      font-weight: 700;
    }
    .contact-value a {
      color: var(--accent-2);
      text-decoration: none;
    }
    /* Responsive */
    @media (max-width: 520px) {
      .main-nav a {
        margin-left: 10px;
        font-size: 0.85rem;
      }

      .hero h1 {
        font-size: 1.5rem;
      }
    }
  </style>
</head>
<body>
  <header class="site-header" id="siteHeader">
    <div class="container header-inner">
      <a class="brand" href="index.php">AquaBill</a>
      <!-- Navigation removed: Home, Login, Register -->
    </div>
  </header>
  <main class="container">
    <section class="hero">
      <h1>Water Data Entry & Billing System</h1>
      <p class="lead">
        A user-friendly platform to manage customer profiles, store water usage data, 
        and generate accurate bills integrated with smart meters.
      </p>
      <div class="cta-row">
        <a class="btn" href="register.php">Get Started</a>
        <button class="btn btn-ghost" onclick="openContactModal()" style="cursor:pointer;">Contact Us</button>
      </div>
    </section>
  </main>
  <footer class="site-footer">
    <div class="container footer-inner">
      <p>© <span id="year"></span> AquaBill — Built for your water utility needs</p>
    </div>
  </footer>
  <div id="contactModal" class="modal-backdrop" style="display:none;">
    <div class="modal">
      <button style="float:right; background:none; border:none; font-size:20px; cursor:pointer;" onclick="closeContactModal()">&times;</button>
      <h3>Contact Us</h3>
      <p style="color:var(--muted); margin-bottom:20px;">Get in touch with us directly:</p>
      <div class="contact-section">
        <div class="contact-label">📞 Phone</div>
        <div class="contact-value">0715458621</div>
      </div>
      <div class="contact-section">
        <div class="contact-label">📧 Email</div>
        <div class="contact-value"><a href="mailto:kennkim2019@gmail.com">kennkim2019@gmail.com</a></div>
      </div>
      <button class="btn" onclick="closeContactModal()" style="width:100%; margin-top:16px;">Close</button>
    </div>
  </div>
  <script>
    document.getElementById('year').textContent = new Date().getFullYear();
    function openContactModal() {
      document.getElementById('contactModal').style.display = 'flex';
    }
    function closeContactModal() {
      document.getElementById('contactModal').style.display = 'none';
    }

    // Close modal when clicking outside of it
    document.getElementById('contactModal').addEventListener('click', function(e) {
      if (e.target === this) {
        closeContactModal();
      }
    });
  </script>
</body>
</html>
