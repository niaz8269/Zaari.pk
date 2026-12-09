# ZAARI — Launch readiness checklist

Honest status as of 2026-12-10. **Done** means built, tested, and (where it says so) live. **You** means it needs your action or decision; I cannot do it or verify it from here. Do not announce the shop until the "Before announcing" items are ticked.

## A. The software (done)
- [x] Shop, bag, checkout (Cash on Delivery and bank transfer), order tracking, accounts, wishlist, reviews — live, tested.
- [x] Procurement and inventory (suppliers, lots, bales, pairs, costs, grading), leads and campaigns, 3D virtual store — live, tested.
- [x] Admin: roles, redirects (301), SEO fields and search preview, drafts/scheduling/preview/duplicate, drag-and-drop ordering, review replies and reports, showroom layouts/lighting/preview.
- [x] Security re-audit with fixes, dependency checks clean (`ZAARI_SECURITY_REPORT.md`).
- [x] Automated tests: 422 server tests; browser tests at four screen sizes with accessibility scans (`ZAARI_FINAL_QA_REPORT.md`).
- [x] Backups before every release (kept on the server in `~/backups`).

## B. Before announcing the shop (you)
- [ ] **Replace the demo content.** The products, photos and collections currently on the site are sample data. Add your real pairs (or let the procurement flow publish them) and remove the samples. Customers must never be able to order a sample.
- [ ] **Business details** in Admin → Settings: real phone and WhatsApp number, support email, address, bank account for transfers (title, bank, number), shipping rates, free-shipping threshold, tax note.
- [ ] **Legal pages**: replace the placeholder Privacy Policy, Terms, Shipping and Returns text with your real policies. Have the wording reviewed for Pakistani consumer and data-protection rules; I am not a lawyer and cannot approve it.
- [ ] **Consent wording**: read the checkout and pop-up consent text (marketing and WhatsApp) and confirm it says what you will actually do.
- [ ] **One real test order on the live site** with your own phone and address (Cash on Delivery), follow it through confirm → ship → deliver in the admin, check the emails, then cancel. Tests cannot prove the live mail account works.
- [ ] **Email authentication**: in the 20i panel make sure SPF and DKIM are on for zaari.pk and send a test to a Gmail address (check it is not in spam).
- [ ] **Cron job**: add the 20i scheduled task (every minute) shown in the deployment notes; then ask me to switch the queue to the database. Without it: no abandoned-cart email, no cart/reservation clean-up, no background mail queue.
- [ ] **Purge the CDN cache** (20i panel) so `robots.txt` and other static files refresh.
- [ ] **Phones**: run the device checklist in `ZAARI_3D_TESTING_REPORT.md` on at least one iPhone and one Android phone, including the 3D store, the pinch-zoom, and the checkout.
- [ ] **Admin accounts**: confirm who has admin/manager access, give each person their own account, use long unique passwords (there is no two-factor sign-in), remove accounts you do not recognise.

## C. Within the first week (you)
- [ ] Google Search Console: verify the site (add the code in Settings), submit `https://zaari.pk/sitemap.xml`, inspect the home page and one product.
- [ ] Google Analytics 4 and/or Meta Pixel: add the IDs in Settings only if you want them; check the shop events arrive (only after consent wording is final).
- [ ] Rich Results Test on a product page; fix anything it flags (`ZAARI_SEO_SETUP_GUIDE.md`).
- [ ] Restore rehearsal: create an empty second database in the 20i panel and ask me to run the restore test (`ZAARI_SECURITY_REPORT.md`).
- [ ] Copy a recent database dump and the uploads folder to your own storage (backups are only on the same server).
- [ ] Delete the old `.env` backups and install zips in the hosting home folder once you are sure you do not need them.
- [ ] Decide on a payment gateway (not connected; recommended to wait until there are regular online-card requests).

## D. Known limits (not defects, but you should know)
- Browser tests ran in Chrome only. Safari and Firefox were not tested by machine.
- Speed scores vary run to run; the heaviest remaining cost is JavaScript on the product and shop pages. Field data from Search Console will tell the truth after some weeks.
- 3D store: tested at four screen sizes in a desktop browser with software graphics; real phone performance is unverified until you run the device checklist.
- Abandoned-cart email is **off** until you tick it in Settings; it only reaches signed-in customers who agreed to marketing email.
- No two-factor sign-in; no automatic off-server backups; no load testing.
