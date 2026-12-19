BALE MOUNTAINS EPIC HIKING - HOSTING GUIDE (standard shared hosting, no Node.js needed)
=====================================================================================

This website runs on ordinary web hosting: Apache or LiteSpeed with PHP 5.6 or newer
(PHP 7.4 / 8.x are fine). There is no database to create, nothing to install with npm,
and no terminal needed. Every cPanel-style plan has what it needs.

WHAT YOU NEED FROM YOUR HOST
- PHP 5.6 or newer (choose PHP 8.1 or 8.2 in "Select PHP Version" if you can).
- .htaccess support (standard on Apache and LiteSpeed).
- Your own domain pointing to the hosting.

STEP BY STEP
1. In your hosting file manager open the folder of your domain. It is usually called
   "public_html".  (If the folder already has a default page such as index.html or
   coming-soon, delete it first.)
2. Upload the zip file and use "Extract" so that the files land DIRECTLY in public_html
   (you should see: index.html, about, api, css, js, img, uploads, install ... there).
3. Open  https://your-domain/install/  in your browser.
   - The green "Server check" at the bottom must show OK for every red item.
   - Choose the OWNER login and the ADMIN login (different usernames and passwords, 8+ characters).
   - Press "Finish setup".
4. Sign in:
     Admin (full control)               https://your-domain/admin/admin/
     Owner (gallery, inbox, reviews)    https://your-domain/admin/
5. Delete the folder "install" from the file manager (extra safety).
6. In your hosting panel turn on the FREE SSL certificate (AutoSSL / Let's Encrypt).
   When https works, open the file ".htaccess" and delete the three "#" signs in front of the
   lines under "Use https" so that everyone is sent to the secure address.
7. Tell Google about the site (free):
   - Google Search Console -> add your domain -> Sitemaps -> type  sitemap.xml  -> Submit.
   - Do the same in Bing Webmaster Tools if you like.

WHAT EACH FOLDER DOES (do not rename them)
  index.html + about, packages, ...   the website pages
  api/                                the small PHP programs (forms, uploads, logins)
  content/                            your texts, colours, gallery list, approved reviews
  uploads/                            your photos (all WebP)
  private/                            logins, messages, pending reviews (protected, never public)
  css/ js/ img/                       design files, scripts, logo and icons
  admin/                              the two dashboards
  install/                            first-time setup (delete after use)

BACKUPS (important)
Download these three folders now and then: content/  uploads/  private/
They contain everything that changes when you use the dashboards.

CONTACT FORM EMAILS
Every message is saved in the Inbox of the dashboards. A copy is also e-mailed to the address in
Page text -> "site.email" (or set 'notify_email' in config.php). If your host has e-mail
sending switched off you still get every message in the Inbox.

CHANGING THE WEB ADDRESS LATER
Open config.php and remove the // in front of 'site_url', then type the new address.
The address is also written inside the pages (search-engine tags). If you change domain, the
simplest way is to run the setup again: delete private/users.php, open /install/, finish setup
(your content and photos stay).

FORGOT A PASSWORD?
Admin can reset the owner's login: Admin dashboard -> My login -> Owner login.
Forgot the admin password: delete the file private/users.php in the file manager, open /install/
and create the two logins again. Nothing else is lost.

THE LOGO AND ICONS
Your logo is used everywhere: website menu, footer, opening screen, dashboards, browser tab (favicon),
phone home-screen icons (iPhone and Android), Windows tiles, Google/Facebook/WhatsApp link previews
(og-image.jpg) and the search-engine data (structured data). Files are in img/ and img/icons/.

IF SOMETHING GOES WRONG
- "Internal Server Error" after upload: in the file manager rename .htaccess to .htaccess-off, reload.
  If the site works, your host blocks one of its settings; contact support or keep it renamed.
- Photos or text do not save: set the folders content, uploads and private to permission 755
  (or 775 if your host asks) and try again.
- Page shows without pictures: make sure everything was extracted directly into public_html and that
  the folder "uploads" has all the photos.
- The website must be at the ROOT of the domain (https://your-domain/), not in a sub-folder.
