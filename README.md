=== WP Card Transfer ===
Contributors: moeinnouri
Tags: woocommerce, card transfer, bank transfer, payment gateway
Requires at least: 6.2
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Developed by: Moein Nouri
LinkedIn: https://linkedin.com/in/moeinnouri/

درگاه پرداخت کارت به کارت برای ووکامرس با مدیریت حساب‌های بانکی، تایمر و ثبت اطلاعات انتقال وجه.

== امکانات نسخه 1.3.1 ==

* رفع خطای بازیابی محصولات هنگام لغو پرداخت؛ حذف فراخوانی متد نامعتبر get_variation().
* حفظ سبد خرید تا زمان ثبت اطلاعات فیش یا توضیحات انتقال وجه.
* بازیابی ایمن محصولات ساده و متغیر در صورت خالی بودن سبد خرید هنگام لغو؛ حفظ شناسه متغیر و ویژگی‌های آن.
* پاک‌سازی سبد خرید فقط پس از ثبت موفق اطلاعات پرداخت مشتری.
* حفظ قابلیت‌های نسخه 1.3.0 شامل دکمه‌های کپی، آپلود Drag & Drop و پنل اطلاعات کارت‌به‌کارت مشتری.

== امکانات نسخه 1.2.0 ==

* تمام امکانات نسخه 1.1.0 شامل درگاه واقعی ووکامرس و Snapshot حساب مقصد.
* شروع تایمر پرداخت از اولین ورود به صفحه پرداخت؛ تازه‌سازی صفحه تایمر را ریست نمی‌کند.
* انقضای سفارش پرداخت‌نشده پس از پایان مهلت و انتقال آن به وضعیت لغوشده.
* امکان بارگذاری رسید JPG، JPEG، PNG، WEBP یا PDF تا حجم ۵ مگابایت.
* امکان ثبت توضیحات متنی انتقال موفق به‌جای بارگذاری فایل.
* ثبت نهایی اطلاعات پرداخت و انتقال سفارش به وضعیت «در انتظار بررسی» (On hold).
* جلوگیری از ثبت چندباره تا زمانی که وضعیت ارسال‌شده تعیین تکلیف شود.
* نمایش متن و پیوند رسید ارسالی در صفحه مدیریت سفارش برای مدیران فروشگاه.
* ارسال ایمیل اطلاع‌رسانی به نشانی مدیر وردپرس پس از ثبت اطلاعات پرداخت.
* استفاده از API رسمی CRUD ووکامرس و اعلام سازگاری HPOS.

== نصب و راه‌اندازی ==

1. ZIP را از افزونه‌ها > افزودن افزونه > بارگذاری افزونه نصب و فعال کنید.
2. از ووکامرس > حساب‌های کارت به کارت حداقل یک حساب فعال ثبت و آن را پیش‌فرض کنید.
3. از ووکامرس > پیکربندی > پرداخت‌ها، درگاه کارت به کارت را فعال کنید.
4. مشتری پس از پرداخت مبلغ، رسید یا توضیحات انتقال را در صفحه اختصاصی ثبت می‌کند.
5. مدیر اطلاعات ارسالی را در صفحه مدیریت سفارش بررسی و پرداخت را دستی تأیید می‌کند.

== نکات امنیتی و عملیاتی ==

* فایل‌های رسید در پوشه بارگذاری‌های وردپرس ذخیره می‌شوند؛ نشانی فایل در متای سفارش ثبت و برای مدیر نمایش داده می‌شود. در سایت‌هایی با الزامات محرمانگی بالا، بهتر است دسترسی مستقیم به پوشه رسیدها با قواعد سرور محدود شود.
* مهلت پیش‌فرض تایمر ۳۰ دقیقه است و از تنظیم wpct_settings با کلید payment_timeout خوانده می‌شود.
* محدودیت ارسال پیش‌فرض از تنظیم max_resubmissions خوانده می‌شود؛ این نسخه یک ارسال اولیه به‌علاوه تعداد دفعات مجاز تنظیم‌شده را می‌پذیرد.
* ارسال رسید یا متن به‌معنی پرداخت موفق نیست. مدیر باید پرداخت را بررسی و وضعیت سفارش را از طریق ووکامرس تأیید کند.
* این بسته از نظر Syntax و ساختار ZIP بررسی شده است؛ آزمون end-to-end در محیط واقعی وردپرس/ووکامرس انجام نشده است.

== Changelog ==

= 1.3.0 =
* Added copy buttons for card, account and IBAN numbers.
* Added a cancel-payment action that cancels the card-transfer order, restores its products and returns the customer to checkout.
* Removed the duplicate post-submission notice.
* Replaced the basic file input with a styled drag-and-drop receipt upload area.
* Added a dedicated customer card-transfer details panel to the WooCommerce admin order screen, including receipt preview/download and transfer text.


= 1.2.0 =
* افزودن تایمر پرداخت با مبدأ اولین بازدید و انقضای سمت سرور.
* افزودن بارگذاری رسید و ثبت توضیحات متنی انتقال.
* افزودن دکمه ثبت نهایی و انتقال سفارش به وضعیت در انتظار بررسی.
* نمایش اطلاعات ارسالی در مدیریت سفارش و اطلاع‌رسانی ایمیلی.

= 1.1.0 =
* پیاده‌سازی درگاه پرداخت WooCommerce Payment Gateway.
* ثبت Snapshot حساب مقصد در سفارش با WooCommerce CRUD.
* انتخاب حساب پیش‌فرض فعال و هدایت به صفحه اختصاصی پرداخت.

= 1.0.0 =
* هسته اولیه افزونه و مدیریت حساب‌های بانکی.

= 1.2.1 =
* Payment details page now renders inside the active theme using get_header() and get_footer(), preserving the theme header, footer, global styles and layout.
* 
* ## License & Copyright

Copyright © 2026 Moein Nouri.

WP Card Transfer is licensed under the GNU General Public License v2.0 or later (GPL-2.0-or-later).

You are free to use, modify, and redistribute this software under the terms of the GPL license.

**Original Developer:** Moein Nouri

**LinkedIn:** https://linkedin.com/in/moeinnouri/

**GitHub:** https://github.com/moeinnourii/wp-card-transfer

Please preserve the original copyright notices and license information when redistributing this software.
