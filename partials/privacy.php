<?php $email = (string)token('email'); ?>
<main class="case-main privacy-main">
  <div class="case-wrap privacy-wrap">
    <a class="case-back" href="index.php"><?=icon('arrow_left',16)?>Back to home</a>
    <header class="privacy-head">
      <p class="case-kicker">Legal</p>
      <h1 class="case-title">Privacy Notice</h1>
      <p class="privacy-updated">Last updated: December 20, 2026</p>
    </header>
    <div class="privacy-body">
      <p>This website is my personal portfolio, run by Edsiel Ursal in Cebu City, Philippines. This notice explains what information I collect when you use it and what I do with it.</p>

      <section aria-labelledby="privacy-collect">
        <h2 id="privacy-collect">What I collect</h2>
        <ul>
          <li><strong>Guestbook:</strong> the name you enter (optional, shown as &ldquo;Anonymous&rdquo; if blank) and the message you submit, displayed publicly on the wall along with your chosen note color. Entries are public, so please don't post personal information. No email address is collected.</li>
          <li><strong>Contact:</strong> your name, email address, company (optional), project needs, budget (optional), and message, used only to reply to you. Submitting the form opens your own email app to send the message to <a href="mailto:<?=e($email)?>"><?=e($email)?></a>. Only when JavaScript is off does the site save those same fields to its database instead.</li>
          <li><strong>Reactions and live presence:</strong> a random session ID kept in your browser tab (<code>sessionStorage</code>) powers the emoji reactions and the &ldquo;Just you here&rdquo; count. The &ldquo;Like this portfolio&rdquo; button stores a random visitor ID in a signed, HttpOnly cookie and a one-way hash of it in the database so one person can like once. These tables do not store your name, email, or raw IP address. My server does keep short-lived rate-limit files keyed by a hash of your IP address, and security logs that may include your IP address and browser user agent, to prevent abuse.</li>
          <li><strong>Analytics:</strong> I do not use analytics, advertising, or third-party tracking cookies. Fonts are self-hosted. Browser <code>localStorage</code> is used only for site preferences (accent color, sound, likes, and Easter eggs), and a first-party session cookie is used for form security (CSRF).</li>
        </ul>
      </section>

      <section aria-labelledby="privacy-use">
        <h2 id="privacy-use">How I use it</h2>
        <p>Only to respond to messages, display guestbook entries, and keep the site working. I do not sell your information or use it for advertising.</p>
      </section>

      <section aria-labelledby="privacy-storage">
        <h2 id="privacy-storage">Where it's stored</h2>
        <?php // TODO: Replace "not deployed yet" with your hosting provider's name before going live. ?>
        <p>This site is not deployed yet. Guestbook entries, likes, reactions, and presence data are stored in a local MySQL/MariaDB database on the same web server running the portfolio (Apache on XAMPP). Emails sent to <?=e($email)?> are processed by Google (Gmail).</p>
      </section>

      <section aria-labelledby="privacy-retention">
        <h2 id="privacy-retention">How long I keep it</h2>
        <p>Contact messages are kept for up to 12 months, then deleted. Guestbook entries stay on the wall until you ask me to remove them. Security logs are cleared about every 90 days.</p>
      </section>

      <section aria-labelledby="privacy-cookies">
        <h2 id="privacy-cookies">Cookies</h2>
        <ul>
          <li><code>like_id</code> &mdash; a signed, random visitor ID used by the like button (kept for 1 year).</li>
          <li><code>liked_portfolio</code> &mdash; remembers that you liked this portfolio (kept for 1 year).</li>
          <li><code>PHPSESSID</code> &mdash; PHP session cookie used for form security (CSRF).</li>
        </ul>
        <p>These first-party cookies are used only for the like button and security, not for tracking or advertising.</p>
      </section>

      <section aria-labelledby="privacy-third-party">
        <h2 id="privacy-third-party">Third-party services</h2>
        <p>When hand tracking is enabled, MediaPipe files load from jsDelivr and Google storage, so those services can see the visitor's IP address. Webcam video is processed only in your browser; it is never uploaded to my server or sent to any third party.</p>
        <p>When you use the AI chat, the messages you type are sent to Groq's API to generate replies, and to Google's Gemini API for portfolio-knowledge embeddings and when Gemini is the configured chat provider. Please do not enter sensitive personal information in the chat. Chat messages are not stored or logged on my server; they are kept only in your browser tab until you reload or close it. Groq and Google process the messages under their own privacy policies.</p>
      </section>

      <section aria-labelledby="privacy-rights">
        <h2 id="privacy-rights">Your rights</h2>
        <p>Under the Philippine Data Privacy Act of 2012 (RA 10173), you can ask to access, correct, or delete your information. Email me at <a href="mailto:<?=e($email)?>"><?=e($email)?></a> and I'll respond as soon as I can.</p>
      </section>

      <section aria-labelledby="privacy-changes">
        <h2 id="privacy-changes">Changes</h2>
        <p>If I update this notice, I'll change the date above.</p>
      </section>
    </div>
    <a class="btn ghost privacy-back" href="index.php"><?=icon('arrow_left',16)?>Back to home</a>
  </div>
</main>
