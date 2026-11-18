<?php
// Manifold Bot: Persian texts. Laid over lang/fa.php before the admin's own edits
// (lang/override and the bot's text editor), so every text here can still be changed
// from the bot or the web panel.

return array_replace_recursive(require __DIR__ . '/fa.texts.php', [
    'manifold' => [
        'admin' => [
            'askUrl' => '🌐 آدرس پنل Manifold را بفرستید، همراه با مسیر پایه‌ی پنل.
مثال: <code>https://panel.example.com:2053/mpanel</code>

همان آدرسی است که صفحه‌ی ورود پنل را با آن باز می‌کنید.',
            'askToken' => '🔑 توکن API پنل را بفرستید.

ساخت توکن از داخل پنل: <b>Settings ← API Tokens ← New token</b> (دسترسی admin)
یا روی سرور پنل: <code>manifold setting -getApiToken -tokenName bot</code>',
            'connectFailed' => '⛔️ اتصال به پنل برقرار نشد:
<code>%s</code>

آدرس (همراه مسیر پایه) و توکن را بررسی کنید و توکن را دوباره بفرستید.',
            'addedSummary' => '🧩 <b>پنل Manifold وصل شد</b>
اینباندهای قابل فروش: <b>{inbounds}</b>
پروتکل‌ها: {protocols}
لوکیشن‌های تعریف‌شده: <b>{locations}</b>

پیش‌فرض: هر خرید یک اکانت روی همه‌ی اینباندها می‌سازد و همه‌چیز (لینک اشتراک، کانفیگ‌ها و فایل‌ها) را تحویل می‌دهد. از دکمه‌ی زیر می‌توانید این را برای پنل، و از تنظیمات هر محصول برای همان محصول، تغییر دهید.',
            'btnOpenProfile' => '🧩 تنظیم سناریوی فروش',
            'notManifold' => 'این بخش فقط برای پنل‌های Manifold است.',
            'gone' => 'این پنل یا محصول دیگر وجود ندارد.',
            'title' => '🧩 <b>سناریوی فروش Manifold</b>',
            'pagePanel' => 'پنل: <b>{panel}</b> (پیش‌فرض همه‌ی محصولات این پنل)',
            'pageProduct' => 'محصول: <b>{product}</b> · پنل {panel}',
            'productInherits' => '↪️ این محصول تنظیمات پنل را دنبال می‌کند. هر چیزی را عوض کنید فقط برای همین محصول ذخیره می‌شود.',
            'productOwn' => '✍️ این محصول تنظیمات اختصاصی دارد؛ موارد تغییرنداده از پنل گرفته می‌شوند.',
            'lineLocations' => '📍 لوکیشن‌ها: {v}',
            'lineProtocols' => '🔌 پروتکل‌ها: {v}',
            'lineInbounds' => '🎯 اینباند دستی: {v}',
            'resolved' => '➡️ هر خرید الان روی <b>{n}</b> اینباند ساخته می‌شود.',
            'resolvedNone' => '⚠️ هیچ اینباند فعالی با این انتخاب جور نیست؛ خرید ناموفق می‌شود.',
            'panelError' => '⚠️ پنل جواب نداد: <code>{msg}</code>',
            'lineAccounts' => '👥 اکانت در هر خرید: <b>{v}</b>',
            'lineVolume' => '📦 حجم: {v}',
            'volumeEach' => 'هر اکانت کل حجم پلن را دارد',
            'volumeSplit' => 'حجم پلن بین اکانت‌ها تقسیم می‌شود',
            'lineIp' => '📱 IP همزمان (V2Ray): {v}',
            'lineUser' => '🔐 اتصال همزمان OpenVPN/L2TP: {v}',
            'lineDevice' => '📲 دستگاه‌های مجاز اشتراک و اپ: {v}',
            'lineSpeed' => '⚡️ محدودیت سرعت: {v}',
            'lineGroup' => '🏷 گروه در پنل: {v}',
            'lineApp' => '📱 نام اپلیکیشن در پیام تحویل: {v}',
            'lineAppUrl' => '⬇️ صفحه‌ی دانلود اپ: {v}',
            'noLimit' => 'بدون محدودیت',
            'none' => '—',
            'all' => 'همه',
            'auto' => 'خودکار (از روی لوکیشن و پروتکل)',
            'autoLong' => 'انتخاب خودکار از روی لوکیشن و پروتکل',
            'deliverTitle' => '📤 <b>آنچه به مشتری تحویل می‌شود:</b>',
            'deliver_sub' => 'لینک اشتراک',
            'deliver_qr' => 'QR اشتراک',
            'deliver_app' => 'ورود به اپ',
            'deliver_app_qr' => 'QR ورود به اپ',
            'deliver_links' => 'کانفیگ‌های V2Ray',
            'deliver_wireguard' => 'فایل WireGuard',
            'deliver_wg_qr' => 'QR وایرگارد',
            'deliver_openvpn' => 'فایل OpenVPN',
            'deliver_l2tp' => 'اطلاعات L2TP',
            'btnLocations' => '📍 لوکیشن‌ها',
            'btnProtocols' => '🔌 پروتکل‌ها',
            'btnInbounds' => '🎯 اینباند دستی',
            'btnPreview' => '👁 پیش‌نمایش خرید',
            'btnAccounts' => '👥 اکانت در خرید: {v}',
            'btnVolumeEach' => '📦 حجم: کامل برای هر اکانت',
            'btnVolumeSplit' => '📦 حجم: تقسیم بین اکانت‌ها',
            'btnIp' => '📱 IP همزمان: {v}',
            'btnUser' => '🔐 OpenVPN/L2TP: {v}',
            'btnDevice' => '📲 دستگاه: {v}',
            'btnSpeed' => '⚡️ سرعت: {v}',
            'btnGroup' => '🏷 گروه پنل',
            'btnApp' => '📱 نام اپ',
            'btnAppUrl' => '⬇️ صفحه‌ی دانلود اپ',
            'btnInherit' => '↩️ برگشت به تنظیمات پنل',
            'btnClose' => '✖️ بستن',
            'btnBack' => '🔙 بازگشت',
            'pickLocations' => '📍 <b>لوکیشن‌ها</b>
لوکیشن‌ها در پنل Manifold (بخش App) تعریف می‌شوند و هر کدام اینباندهای چند سرور و چند پروتکل را کنار هم می‌گذارد. «همه» یعنی همه‌ی اینباندهای پنل.',
            'noLocations' => 'هنوز لوکیشنی در پنل تعریف نشده است؛ با «همه» همه‌ی اینباندها استفاده می‌شوند.',
            'pickProtocols' => '🔌 <b>پروتکل‌ها</b>
فقط اینباندهای این پروتکل‌ها به اکانت اضافه می‌شوند.',
            'pickInbounds' => '🎯 <b>اینباند دستی</b>
اگر اینجا چیزی انتخاب کنید، همین اینباندها استفاده می‌شوند و انتخاب لوکیشن و پروتکل نادیده گرفته می‌شود.',
            'previewTitle' => '👁 <b>یک خرید با این تنظیمات</b>
{accounts} اکانت می‌سازد، هر کدام روی این اینباندها:',
            'previewVolume' => '📦 {v}',
            'askAccounts' => '👥 چند اکانت برای هر خرید ساخته شود؟ (۱ تا ۲۰)
مقدار فعلی: <b>{v}</b>

مثال: برای پلن «WireGuard دو کاربره» عدد ۲ را بفرستید تا هر نفر کانفیگ جداگانه بگیرد.',
            'askNumber' => '{field}
مقدار فعلی: <b>{v}</b>

عدد جدید را بفرستید (۰ یعنی بدون محدودیت).',
            'askText' => '{field}
مقدار فعلی: <b>{v}</b>

مقدار جدید را بفرستید (برای پاک کردن، ۰ بفرستید).',
            'field_accounts' => 'تعداد اکانت در هر خرید',
            'field_ip_limit' => '📱 تعداد IP همزمان روی اینباندهای V2Ray برای هر اکانت',
            'field_user_limit' => '🔐 تعداد اتصال همزمان OpenVPN و L2TP برای هر اکانت',
            'field_device_limit' => '📲 تعداد دستگاه‌هایی که می‌توانند اشتراک را بگیرند یا وارد اپ شوند',
            'field_speed_limit' => '⚡️ محدودیت سرعت هر اکانت (مگابیت بر ثانیه، در هر جهت)',
            'field_group' => '🏷 نام گروه این اکانت‌ها در پنل',
            'field_app_name' => '📱 نام اپلیکیشنی که در پیام تحویل نوشته می‌شود',
            'field_app_url' => '⬇️ صفحه‌ی دانلود اپ (لینکی که با https:// شروع می‌شود)؛ زیر کد QR ورود به‌صورت دکمه نمایش داده می‌شود',
            'badUrl' => '⛔️ لینکی بفرستید که با https:// شروع شود (یا 0 برای پاک کردن).',
            'badNumber' => '⛔️ یک عدد بفرستید.',
            'badAccounts' => '⛔️ عددی بین ۱ تا ۲۰ بفرستید.',
            'switchPickPanel' => 'اول از «✏️ مدیریت پنل» پنلی را که می‌خواهید به Manifold منتقل شود باز کنید، بعد /tomanifold را بفرستید.',
            'switchAlready' => 'این پنل همین حالا Manifold است.',
            'switchIntro' => '🔀 <b>انتقال پنل «{panel}» ({type}) به Manifold</b>

قبل از این کار، کاربران این پنل را با بخش وارد کردن کاربران از پنل‌های دیگر، در Manifold وارد کنید؛ Manifold نام کاربری و لینک اشتراک قبلی را نگه می‌دارد. بعد از انتقال، همه‌ی سرویس‌های این پنل در ربات از Manifold خوانده و مدیریت می‌شوند.',
            'switchReport' => '🔀 <b>بررسی پنل «{panel}»</b>

سرویس‌های فعال: <b>{total}</b>
در Manifold پیدا شد: <b>{found}</b>
پیدا نشد: <b>{missing}</b>

اگر همه پیدا شده‌اند، دکمه‌ی زیر را بزنید.',
            'switchMissing' => '⚠️ این سرویس‌ها در Manifold نیستند و بعد از انتقال «پیدا نشد» نشان داده می‌شوند: {list}',
            'btnSwitch' => '🔀 انتقال این پنل به Manifold',
            'switchDone' => '✅ پنل «{panel}» حالا از Manifold سرویس می‌دهد. سناریوی فروش آن را از دکمه‌ی زیر تنظیم کنید.',
            'saved' => '✅ ذخیره شد.',
            'lookTitle' => '🎨 <b>ظاهر ربات: ایموجی متحرک و رنگ دکمه‌ها</b>',
            'lookPack' => '📦 بسته‌ی ایموجی: <b>{pack}</b> · {n} ایموجی',
            'lookSample' => 'ایموجی‌هایی که متحرک نمایش داده می‌شوند: {emoji}',
            'lookEmpty' => 'هنوز بسته‌ای وارد نشده است؛ ربات ایموجی‌های معمولی را نشان می‌دهد.',
            'lookButtons' => 'ایموجی متحرک روی دکمه‌ها',
            'lookMessages' => 'ایموجی متحرک در متن پیام‌ها',
            'lookStyles' => 'رنگ دکمه‌ها (پرداخت و تایید سبز، حذف قرمز، خرید آبی)',
            'lookButtonsShort' => 'دکمه‌ها',
            'lookMessagesShort' => 'پیام‌ها',
            'lookStylesShort' => 'رنگ دکمه‌ها',
            'lookPremium' => 'ℹ️ تلگرام ایموجی متحرک ربات را فقط وقتی نشان می‌دهد که <b>صاحب ربات</b> (حسابی که ربات را در BotFather ساخته) تلگرام پرمیوم داشته باشد. در غیر این صورت ربات خودکار ایموجی معمولی می‌فرستد و چیزی خراب نمی‌شود.

هر ایموجی معمولی در متن‌ها و ابتدای دکمه‌ها که در بسته باشد، با نسخه‌ی متحرک همان ایموجی جایگزین می‌شود؛ لازم نیست متن‌ها را دستی ویرایش کنید.',
            'btnImportPack' => '📥 وارد کردن بسته',
            'btnImportTelegram' => '✨ ایموجی‌های رسمی تلگرام',
            'btnAddEmoji' => '➕ افزودن ایموجی تکی',
            'btnClearEmoji' => '🗑 حذف همه',
            'askPack' => '📥 لینک بسته‌ی ایموجی را بفرستید.
مثال: <code>https://t.me/addemoji/NAME</code>

هر ایموجی بسته، جایگزین ایموجی معمولی‌ای می‌شود که در تلگرام به آن نسبت داده شده است. ایموجی‌هایی که از قبل تنظیم کرده‌اید عوض نمی‌شوند.',
            'askEmoji' => '➕ یک پیام بفرستید که ایموجی‌های پرمیوم دلخواه را داشته باشد (می‌توانید چندتا را با هم بفرستید).
هر کدام جایگزین ایموجی معمولی‌ای می‌شود که نماینده‌ی آن است.',
            'packFailed' => '⛔️ بسته پیدا نشد یا خوانده نشد: <code>{msg}</code>',
            'packImported' => '✅ بسته‌ی «{title}» وارد شد: {added} ایموجی جدید، در مجموع {total} ایموجی.',
            'packImportedShort' => '✅ {added} ایموجی اضافه شد',
            'noPremiumEmoji' => '⛔️ در این پیام ایموجی پرمیوم پیدا نشد. ایموجی را از بخش ایموجی‌های پرمیوم تلگرام انتخاب کنید.',
            'emojiAdded' => '✅ این ایموجی‌ها متحرک شدند: {emoji}',
        ],
        'delivery' => [
            'header' => '✅ <b>سرویس شما آماده است</b>',
            'headerTest' => '🎁 <b>اکانت تست شما آماده است</b>',
            'headerRenewed' => '♻️ <b>سرویس شما تمدید شد</b>',
            'headerResent' => '📦 <b>اطلاعات اتصال سرویس شما</b>',
            'headerMoved' => '📍 <b>اطلاعات اتصال در لوکیشن جدید</b>',
            'resending' => 'اطلاعات اتصال دوباره ارسال می‌شود…',
            'headerNewLink' => '🔄 <b>لینک‌های جدید سرویس شما</b>
لینک‌ها و فایل‌های قبلی دیگر کار نمی‌کنند.',
            'summary' => '🛍 سرویس: {product}
📍 لوکیشن: {location}
📦 حجم: {volume}
⏳ مدت: {days}',
            'summaryAccounts' => '👥 این سرویس برای <b>{count}</b> نفر است؛ هر نفر اکانت جداگانه‌ی خودش را دارد.',
            'summaryFooter' => '👇 اطلاعات اتصال در پیام‌های بعدی است. اگر نمی‌دانید از کدام استفاده کنید، دکمه‌ی آموزش را بزنید.',
            'volumeGb' => '{gb} گیگابایت',
            'volumeMb' => '{mb} مگابایت',
            'days' => '{days} روز',
            'hours' => '{hours} ساعت',
            'unlimited' => 'نامحدود',
            'accountTitleOne' => '👤 <b>نام کاربری:</b> {email}',
            'accountTitleMany' => '👤 <b>کاربر {n} از {count}</b> · {email}',
            'subscription' => '🔗 <b>لینک اشتراک</b>
برای برنامه‌هایی مثل v2rayNG، Hiddify، Streisand و v2Box (روی لینک بزنید تا کپی شود):
{url}',
            'app' => '📱 <b>ورود به اپلیکیشن {app}</b>
لینک اشتراک: {url}
نام کاربری: {username}

راحت‌ترین راه: در برنامه «اسکن کد QR ورود» را بزنید و کد QR ورود را که پایین‌تر فرستاده می‌شود اسکن کنید، یا این لینک ورود را کپی کنید و در خانه‌ی لینک اشتراک برنامه بچسبانید:
{signin}',
            'appQr' => '📲 <b>کد QR ورود به {app}</b>
در برنامه «اسکن کد QR ورود» را بزنید و این کد را اسکن کنید. اگر این پیام روی همان گوشی است، از صفحه‌ی ورود «انتخاب عکس QR» را بزنید و این عکس را انتخاب کنید.
نام کاربری: {username}',
            'appQrMany' => '📲 <b>کد QR ورود به {app}</b> · کاربر {n}
در برنامه «اسکن کد QR ورود» را بزنید و این کد را اسکن کنید، یا این عکس را از گالری انتخاب کنید.
نام کاربری: {username}',
            'appDownload' => '⬇️ دانلود {app}',
            'appDefaultName' => 'ما',
            'l2tp' => '🔐 <b>اتصال L2TP/IPsec</b> {remark}
بدون نصب برنامه، از تنظیمات VPN خود گوشی یا ویندوز:
نوع: <b>L2TP/IPsec با کلید (PSK)</b>
سرور: {server}
نام کاربری: {username}
رمز عبور: {password}
کلید IPsec (PSK): {psk}',
            'l2tpNoIpsec' => '🔐 <b>اتصال L2TP</b> {remark}
سرور: {server}
نام کاربری: {username}
رمز عبور: {password}',
            'links' => '🧷 <b>کانفیگ‌ها</b> (هر کدام را جداگانه هم می‌توانید وارد برنامه کنید)',
            'filesBelow' => '📎 فایل‌های وایرگارد و OpenVPN در پیام‌های بعدی ارسال می‌شوند.',
            'wireguardFile' => '🛡 <b>WireGuard</b> · {remark}
این فایل را در برنامه‌ی WireGuard با گزینه‌ی «Import from file» باز کنید.',
            'wireguardQr' => '🛡 <b>WireGuard</b> · {remark}
در برنامه‌ی WireGuard گوشی، گزینه‌ی «Scan from QR code» را بزنید و این تصویر را اسکن کنید.',
            'openvpnFile' => '🔒 <b>OpenVPN</b> · {remark}
این فایل را در برنامه‌ی OpenVPN Connect باز کنید؛ نام کاربری و رمز داخل فایل است.',
            'accountsInService' => '👥 <b>کاربران این سرویس</b>',
            'accountLine' => '{n}. {email} · {status} · مصرف {used}',
            'appLine' => '📱 ورود به اپ: لینک اشتراک همین سرویس + نام کاربری {username}',
            'resendButton' => '📦 دریافت دوباره‌ی اطلاعات اتصال',
        ],
    ],
    'keyboard' => [
        'manifoldPanel' => '🧩 Manifold (پیشنهادی: همه‌ی پروتکل‌ها در یک پنل)',
        'mfSalesProfile' => '🧩 سناریوی فروش و تحویل',
        'mfProductProfile' => '🧩 تنظیمات Manifold',
        'mfAppearance' => '🎨 ظاهر و ایموجی متحرک',
        // Customer buttons, reworded with the rest of the customer texts.
        'refreshInfo' => '🔄 به‌روزرسانی',
        'infoRefreshed' => '🔄 به‌روز شد',
        'viewTutorial' => '📖 آموزش اتصال',
        'sendDisruptionReport' => '📡 گزارش قطعی',
        'deleteService' => '🗑 حذف سرویس',
        'sendMessageToSupport' => '💬 پیام به پشتیبانی',
        'selectCustomName' => '✍️ انتخاب نام دلخواه',
        'rejoin' => '📢 عضویت دوباره در کانال',
    ],
    'Admin' => [
        'report' => [
            'aboutBot' => "🧩 <b>Manifold Bot</b> · نسخه‌ی %s\n\n<blockquote>🔌 پنل پیشنهادی: Manifold؛ همه‌ی پروتکل‌ها در یک پنل.</blockquote>\n\n<blockquote>📜 بر پایه‌ی Mirza Bot (مجوز AGPL-3.0). سورس همین نسخه از دکمه‌ی زیر در دسترس است.</blockquote>",
            'btnDonate' => '📦 سورس Manifold Bot',
        ],
    ],
], require __DIR__ . '/growth.fa.php');
