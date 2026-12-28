<?php
// Manifold Bot: Persian texts. Laid over lang/fa.php before the admin's own edits
// (lang/override and the bot's text editor), so every text here can still be changed
// from the bot or the web panel.

return array_replace_recursive(require __DIR__ . '/fa.texts.php', [
    'manifold' => [
        // The button that opens the customer's subscription page (manifold/src/MiniApp.php).
        'miniApp' => [
            'intro' => '📱 همه‌ی کانفیگ‌ها و راهنمای قدم‌به‌قدم اتصال در صفحه‌ی اشتراک شماست:',
            'open' => '📱 مشاهده کامل اشتراک و راهنمای اتصال',
            'openNumbered' => '📱 اشتراک کاربر {n} و راهنمای اتصال',
        ],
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
            'linePlan' => '🧩 محتوای پلن: {v}',
            'lineProtocols' => '🔌 فقط این پروتکل‌ها: {v}',
            'lineInbounds' => '🎯 اینباند دستی: {v}',
            'resolved' => '➡️ هر خرید روی <b>{n}</b> اینباند ساخته می‌شود: {kinds}',
            'warnNoInbound' => '⚠️ {kind} در پلن هست ولی اینباند فعالی از آن در این لوکیشن‌ها نیست.',
            'warnNotDelivered' => '⚠️ اکانت {kind} ساخته می‌شود ولی تحویل آن پایین‌تر خاموش است.',
            'kind_xray' => 'V2Ray',
            'kind_wireguard' => 'WireGuard',
            'kind_openvpn' => 'OpenVPN',
            'kind_l2tp' => 'L2TP',
            'keepOneProtocol' => 'حداقل یک پروتکل باید در پلن بماند.',
            'allProtocols' => 'همه‌ی پروتکل‌ها',
            'btnOnlyVpn' => '🔐 فقط OpenVPN · L2TP · WireGuard',
            'btnOnlyXray' => '🌐 فقط V2Ray',
            'linePrimary' => '📄 فایل OpenVPN/WireGuard پلن چندلوکیشنی: {v}',
            'primaryFirst' => 'اولین لوکیشن',
            'btnPrimary' => '📄 لوکیشن فایل اصلی',
            'pickPrimary' => '📄 <b>لوکیشن فایل اصلی</b>
وقتی پلن چند لوکیشن دارد، فایل OpenVPN و WireGuard همین لوکیشن فرستاده می‌شود و زیرش دکمه‌ای برای دانلود فایل بقیه‌ی لوکیشن‌ها از صفحه‌ی پنل می‌آید.',
            'btnTemplates' => '📝 قالب پیام تحویل (متن‌ها)',
            'resolvedNone' => '⚠️ هیچ اینباند فعالی با این انتخاب جور نیست؛ خرید ناموفق می‌شود.',
            'panelError' => '⚠️ پنل جواب نداد: <code>{msg}</code>',
            'lineAccounts' => '👥 اکانت در هر خرید: <b>{v}</b>',
            'lineVolume' => '📦 حجم: {v}',
            'volumeEach' => 'هر اکانت کل حجم پلن را دارد',
            'volumeSplit' => 'حجم پلن بین اکانت‌ها تقسیم می‌شود',
            'lineIp' => '📱 IP همزمان (V2Ray): {v}',
            'lineUser' => '🔐 کاربر همزمان OpenVPN/L2TP/WireGuard: {v}',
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
            'deliverTitle' => '📤 <b>تحویل به مشتری:</b>',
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
            'btnProtocols' => '🔌 پروتکل‌ها (جزئی)',
            'btnInbounds' => '🎯 اینباند دستی',
            'btnPreview' => '👁 پیش‌نمایش خرید',
            'btnAccounts' => '👥 اکانت در خرید: {v}',
            'btnVolumeEach' => '📦 حجم: کامل برای هر اکانت',
            'btnVolumeSplit' => '📦 حجم: تقسیم بین اکانت‌ها',
            'btnIp' => '📱 IP همزمان: {v}',
            'btnUser' => '🔐 کاربر همزمان: {v}',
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
            'pickProtocols' => '🔌 <b>محتوای پلن</b>
هر چه ✅ است به اکانت‌های این پلن اضافه می‌شود؛ هر مورد را بزنید تا روشن یا خاموش شود.
پلن بدون V2Ray: «فقط OpenVPN · L2TP · WireGuard».',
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
            'field_user_limit' => '🔐 تعداد کاربر همزمان روی OpenVPN، L2TP و WireGuard برای هر اکانت',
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
            'npIntro' => '🧩 این محصول روی Manifold فروخته می‌شود. محدودیت‌های پلن را مشخص کنید (۴ سؤال کوتاه):',
            'npAsk_user_limit' => '👥 <b>چند کاربره؟</b> ({step}/{steps})
تعداد کاربر همزمان روی OpenVPN، L2TP و WireGuard برای هر اکانت، با هم. تک‌کاربره = ۱
هر اکانت یک کلید WireGuard دارد: دو دستگاه نمی‌توانند همزمان به WireGuard یک لوکیشن وصل شوند. برای این کار، اکانت‌های پلن را ۲ کنید.',
            'npAsk_ip_limit' => '📱 <b>IP لیمیت</b> ({step}/{steps})
تعداد IP همزمان روی V2Ray برای هر اکانت.',
            'npAsk_device_limit' => '📲 <b>HWID لیمیت</b> ({step}/{steps})
تعداد دستگاه‌هایی که می‌توانند اشتراک را بگیرند یا وارد اپ شوند.',
            'npAsk_speed_limit' => '⚡️ <b>لیمیت سرعت</b> ({step}/{steps})
مگابیت بر ثانیه، در هر جهت.',
            'npUnlimited' => '♾ نامحدود',
            'npNoSpeedLimit' => '♾ بدون محدودیت',
            'npInherit' => '⏭ مثل تنظیمات پنل',
            'npSkipAll' => '⏩ بقیه مثل پنل',
            'npFromPanel' => 'مثل پنل',
            'npShort_user_limit' => '👥 کاربر همزمان: {v}',
            'npShort_ip_limit' => '📱 IP لیمیت: {v}',
            'npShort_device_limit' => '📲 HWID لیمیت: {v}',
            'npShort_speed_limit' => '⚡️ سرعت: {v}',
            'npDone' => '✅ محدودیت‌های این پلن:
{summary}

بعداً از «🧩 تنظیمات Manifold» همین محصول قابل تغییر است.',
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
        // The certificate check of panel connections (manifold/src/Tls.php).
        'tls' => [
            'ask' => '🔐 <b>گواهی این آدرس عمومی نیست</b>
هیچ مرجع معتبری گواهی <code>{host}</code> را تأیید نمی‌کند (گواهی شخصی، منقضی، بدون زنجیره‌ی کامل، یا برای نام دیگر).

نام‌های گواهی: <code>{names}</code>
صادرکننده: {issuer}
اعتبار تا: {until}
اثر انگشت SHA-256:
<code>{fp}</code>

این اثر انگشت را با گواهی روی سرور پنل مقایسه کنید. روی سرور پنل:
<code>openssl x509 -noout -fingerprint -sha256 -in cert.pem</code>

اگر یکی است تأیید کنید؛ از آن پس ربات فقط همین گواهی را از این آدرس قبول می‌کند.',
            'btnTrust' => '✅ همین گواهی مورد اعتماد است',
            'trusted' => '✅ گواهی <code>{host}</code> ذخیره شد. ربات از این پس فقط همین گواهی را از این آدرس قبول می‌کند (گواهی عمومی معتبر همیشه قبول است).',
            'stale' => 'گواهی این آدرس دوباره عوض شده است؛ پیام تازه‌تر را تأیید کنید.',
            'pinnedFirst' => '🔐 <b>گواهی یک پنل ثبت شد</b>
ربات از این نسخه گواهی پنل‌ها را بررسی می‌کند. گواهی <code>{host}</code> عمومی نیست، پس همین گواهی که الان دیده شد برای آن ذخیره شد و از این پس فقط همین قبول می‌شود.

نام‌های گواهی: <code>{names}</code>
صادرکننده: {issuer}
اعتبار تا: {until}
اثر انگشت SHA-256:
<code>{fp}</code>

لازم نیست کاری بکنید. برای اطمینان می‌توانید آن را با گواهی روی سرور پنل مقایسه کنید؛ اگر یکی نبود، رمز یا توکن پنل را عوض کنید.',
            'keptName' => '🔐 <b>گواهی یک پنل ثبت شد</b>
ربات از این نسخه گواهی پنل‌ها را بررسی می‌کند. گواهی <code>{host}</code> معتبر است ولی برای نام <code>{name}</code> صادر شده، نه برای این آدرس. از این پس از این آدرس فقط گواهی معتبر همین نام قبول می‌شود؛ تمدید آن کاری لازم ندارد.

صادرکننده: {issuer}
اعتبار تا: {until}
اثر انگشت SHA-256:
<code>{fp}</code>

لازم نیست کاری بکنید، مگر این که این نام مال پنل شما نباشد.',
            'refusedNew' => '⛔️ <b>ربات به <code>{host}</code> وصل نشد: گواهی آن تأیید نشده است</b>
هیچ مرجع معتبری این گواهی را تأیید نمی‌کند و شما هم آن را تأیید نکرده‌اید. تا آن موقع خرید، تمدید و نمایش سرویس‌های این پنل کار نمی‌کند؛ توکن و رمز پنل ارسال نشده است.

نام‌های گواهی: <code>{names}</code>
صادرکننده: {issuer}
اعتبار تا: {until}
اثر انگشت SHA-256:
<code>{fp}</code>

اگر این همان گواهی روی سرور پنل است، دکمه‌ی زیر را بزنید. راه بهتر: یک گواهی معتبر برای دامنه‌ی پنل بگیرید.',
            'refusedChanged' => '⛔️ <b>گواهی <code>{host}</code> عوض شده است و ربات به آن وصل نشد</b>
یا گواهی پنل را خودتان عوض کرده‌اید، یا کسی بین ربات و پنل قرار گرفته است. تا وقتی تأیید نکنید خرید، تمدید و نمایش سرویس‌های این پنل کار نمی‌کند؛ توکن و رمز پنل ارسال نشده است.

گواهی تازه:
نام‌ها: <code>{names}</code>
صادرکننده: {issuer}
اعتبار تا: {until}
اثر انگشت SHA-256:
<code>{fp}</code>

اثر انگشت قبلی:
<code>{old}</code>

فقط اگر گواهی را خودتان عوض کرده‌اید دکمه‌ی زیر را بزنید.',
            'refusedShort' => 'گواهی SSL سرور {host} تأیید نشده یا عوض شده است؛ پیام جداگانه‌ی ربات به مدیر اصلی اثر انگشت آن و دکمه‌ی تأیید را دارد.',
        ],
        // table.php opened in a browser (manifold/src/Maintenance.php).
        'maintenance' => [
            'ask' => 'این صفحه جدول‌های دیتابیس را به‌روز و وبهوک را دوباره تنظیم می‌کند. توکن ربات را وارد کنید (همان که از BotFather گرفته‌اید).',
            'wrong' => 'توکن ربات درست نیست.',
            'button' => 'به‌روزرسانی',
            'done' => '✅ جدول‌های دیتابیس به‌روز و وبهوک تنظیم شد.',
        ],
        // Refusals of the security checks (P1-01, P2-03).
        'security' => [
            'ticketNotYours' => '⛔️ این پیام برای شما نیست. فقط پشتیبانِ همین بخش یا فرستنده‌ی پیام می‌تواند به آن جواب دهد.',
            'roleTooLow' => '⛔️ این کار فقط از مدیر کل یا ادمینِ فروش برمی‌آید.',
            'cronCurl' => "اگر هاست شما فقط اجرای یک آدرس را دارد (curl)، این خط را در کرون‌جاب بگذارید:\n<code>%s</code>",
        ],
        'delivery' => [
            'header' => '✅ <b>سرویس شما آماده است</b>',
            'headerTest' => '🎁 <b>اکانت تست شما آماده است</b>',
            'headerRenewed' => '♻️ <b>سرویس شما تمدید شد</b>',
            'headerResent' => '📦 <b>اطلاعات اتصال سرویس</b>',
            'headerMoved' => '📍 <b>اطلاعات اتصال در لوکیشن جدید</b>',
            'resending' => 'اطلاعات اتصال دوباره ارسال می‌شود…',
            'headerNewLink' => '🔄 <b>لینک‌های جدید سرویس</b> (لینک‌ها و فایل‌های قبلی دیگر کار نمی‌کنند)',
            'volumeGb' => '{gb} گیگ',
            'volumeMb' => '{mb} مگ',
            'days' => '{days} روز',
            'hours' => '{hours} ساعت',
            'unlimited' => 'نامحدود',
            'appDownload' => '⬇️ دانلود {app}',
            'appDefaultName' => 'برنامه',
            'appCopy' => '📲 ورود به {app} (کپی کنید و در برنامه بچسبانید):
{signin}',
            'sampleProduct' => 'پلن ۵۰ گیگ',
            'accountsInService' => '👥 <b>کاربران این سرویس</b>',
            'accountLine' => '{n}. {email} · {status} · مصرف {used}',
            'appLine' => '📱 ورود به اپ: لینک اشتراک همین سرویس + نام کاربری {username}',
            'resendButton' => '📦 دریافت دوباره‌ی اطلاعات اتصال',
            'headerAdded' => '➕ <b>اطلاعات اتصال کاربر جدید</b>
سرویس شما حالا {count} کاربره است؛ هر کاربر با اطلاعات خودش وصل شود.',
            'accountsRemoved' => 'ℹ️ سرویس شما با پلن جدید {count} کاربره شد. اتصال با {list} دیگر کار نمی‌کند.',
            'accountsWillGo' => '⚠️ <b>این پلن {count} کاربره است.</b>
با این تمدید، این حساب همان لحظه حذف می‌شود و دیگر وصل نمی‌شود:
{list}',
            'accountsWillGoMany' => '⚠️ <b>این پلن {count} کاربره است.</b>
با این تمدید، این حساب‌ها همان لحظه حذف می‌شوند و دیگر وصل نمی‌شوند:
{list}',
        ],
        // The delivery's blocks. Each is a template the admin edits from the bot
        // (sale scenario → 📝 delivery templates); values such as {username} arrive in
        // <code>, so a tap copies them.
        // A Manifold plan in its pre-invoice.
        'plan' => [
            'locations' => '🌍 لوکیشن‌ها: {v}',
            'count' => '({n} لوکیشن)',
            'protocols' => '🔌 پروتکل‌ها: {v}',
            'users' => '👥 کاربر همزمان: {v}',
            'unlimited' => 'نامحدود',
        ],
        'templates' => [
            'lang' => 'fa',
            'defaults' => [
                'header' => '{title}
<b>{product}</b> · ⏳ {days} · 📦 {volume}',
                'account' => '👥 <b>کاربر {n} از {count}</b>',
                'openvpn' => '🔒 <b>OpenVPN</b> {location}
username: {username}
password: {password}',
                'wireguard' => '🛡 <b>WireGuard</b> {location}',
                'more' => '📥 فایل {protocol} بقیه‌ی لوکیشن‌ها ({count})',
                'wireguard_qr' => '🛡 <b>WireGuard</b> · QR',
                'l2tp' => '🔐 <b>L2TP</b>
server: {server}
username: {username}
password: {password}
psk: {psk}',
                'l2tp_noipsec' => '🔐 <b>L2TP</b>
server: {server}
username: {username}
password: {password}',
                'sub' => '🔗 <b>لینک اشتراک</b>
{url}',
                'username' => '👤 <b>نام کاربری:</b> {username}',
                'app_button' => '📲 ورود خودکار به {app}',
                // The sign-in is the button above; a text link here would repeat it.
                'app' => '',
                'app_qr' => '📲 QR ورود به {app} · {username}',
                'links' => '🧷 <b>کانفیگ‌ها</b>
{links}',
            ],
            'title' => '📝 <b>قالب پیام تحویل</b> · زبان {lang}',
            'intro' => 'پیام تحویل از این بخش‌ها ساخته می‌شود. هر بخش را بزنید تا متن، جای‌گذارها و نمونه‌اش را ببینید و عوضش کنید.
✍️ تغییر داده‌شده · 🚫 خالی (نمایش داده نمی‌شود)

ترتیب: فایل OpenVPN، فایل WireGuard (در پلن چندلوکیشنی فقط یک لوکیشن، با دکمه‌ی بقیه)، بعد یک پیام با سرتیتر، L2TP، لینک اشتراک و نام کاربری، و زیرش دکمه‌ی ورود به اپ.
روشن/خاموش کردن هر بخش برای هر پنل یا محصول در «سناریوی فروش» است. این قالب‌ها برای همه‌ی پنل‌ها یکی است.',
            'block_header' => 'سرتیتر',
            'block_account' => 'شماره‌ی کاربر',
            'block_openvpn' => 'زیر فایل OpenVPN',
            'block_wireguard' => 'زیر فایل WireGuard',
            'block_wireguard_qr' => 'زیر QR وایرگارد',
            'block_l2tp' => 'L2TP/IPsec',
            'block_l2tp_noipsec' => 'L2TP بدون IPsec',
            'block_sub' => 'لینک اشتراک',
            'block_username' => 'نام کاربری',
            'block_more' => 'دکمه‌ی لوکیشن‌های دیگر',
            'block_app_button' => 'دکمه‌ی ورود به اپ',
            'block_app' => 'لینک متنی ورود به اپ',
            'block_app_qr' => 'زیر QR ورود به اپ',
            'block_links' => 'کانفیگ‌های V2Ray',
            'help_header' => 'خط اول پیام. {title} همان «سرویس شما آماده است» / «تمدید شد» / … است.',
            'help_account' => 'فقط در پلن چندکاربره، بالای پیام هر کاربر.',
            'help_openvpn' => 'زیر فایل .ovpn. {location} نام لوکیشن با پرچم است (مثل «· 🇩🇪 Germany»).',
            'help_wireguard' => 'زیر فایل .conf. {location} نام لوکیشن با پرچم است.',
            'help_more' => 'متن دکمه‌ی زیر فایل، وقتی پلن چند لوکیشن دارد؛ صفحه‌ی همه‌ی لوکیشن‌ها را در پنل باز می‌کند. فقط متن ساده.',
            'help_app_button' => 'متن دکمه‌ی سبز زیر پیام که با یک بار زدن اپ را باز و وارد می‌کند. فقط متن ساده؛ خالی یعنی بدون دکمه.',
            'help_wireguard_qr' => 'زیر QR هر کانفیگ وایرگارد (اگر «QR وایرگارد» روشن باشد).',
            'help_l2tp' => 'برای هر سرور L2TP که کلید IPsec دارد.',
            'help_l2tp_noipsec' => 'برای سرور L2TP بدون IPsec.',
            'help_sub' => 'لینک اشتراک؛ در پلن بدون V2Ray فقط برای ورود به اپ نشان داده می‌شود.',
            'help_username' => 'نام کاربری اکانت.',
            'help_app' => 'لینک متنی داخل پیام (پیش‌فرض خالی، چون دکمه‌ی ورود هست). {link} آدرسی است که اپ را باز و وارد می‌کند. {signin} لینک dtconnect:// برای کپی است.',
            'help_app_qr' => 'زیر QR ورود به اپ (اگر «QR ورود به اپ» روشن باشد).',
            'help_links' => 'لیست کانفیگ‌های V2Ray (اگر «کانفیگ‌های V2Ray» روشن باشد).',
            'customMark' => ' ✍️',
            'currentText' => 'متن فعلی:',
            'hidden' => '🚫 خالی؛ این بخش نمایش داده نمی‌شود.',
            'vars' => 'جای‌گذارها: {vars}',
            'sampleTitle' => 'نمونه:',
            'sampleProduct' => 'پلن ۵۰ گیگ',
            'btnEdit' => '✏️ نوشتن متن جدید',
            'btnHide' => '🚫 خالی کن',
            'btnDefault' => '↩️ متن پیش‌فرض',
            'btnBackList' => '🔙 فهرست قالب‌ها',
            'btnSample' => '👁 نمونه‌ی کامل پیام تحویل',
            'btnResetAll' => '♻️ همه به پیش‌فرض',
            'btnResetConfirm' => '♻️ بله، همه برگردند',
            'resetAsk' => 'همه‌ی قالب‌های پیام تحویل به متن پیش‌فرض برگردند؟',
            'resetDone' => 'همه‌ی قالب‌ها به پیش‌فرض برگشتند.',
            'askText' => '✏️ متن جدید «{name}» را بفرستید.

جای‌گذارها: {vars}
می‌توانید با ابزار قالب‌بندی تلگرام متن را پررنگ، مونو یا لینک کنید، یا تگ HTML بنویسید (مثل <code>&lt;b&gt;…&lt;/b&gt;</code>). مقدارهایی مثل {username} خودشان مونو و قابل کپی هستند.

متن فعلی (برای کپی و ویرایش):
<code>{current}</code>',
            'askAgain' => 'متن را به‌صورت پیام بفرستید.',
            'badHtml' => '⛔️ تلگرام این متن را قبول نکرد:
<code>{msg}</code>
تگ‌ها را بررسی کنید (هر تگ باید بسته شود) و دوباره بفرستید.',
            'savedTpl' => '✅ ذخیره شد؛ نمونه‌ی همین بخش بالاتر فرستاده شد.',
            'unknownVars' => '⚠️ این جای‌گذارها مال این بخش نیستند و همان‌طور نوشته می‌شوند: {vars}',
            'sampleIntro' => '👁 <b>نمونه‌ی پیام تحویل</b> با مقدارهای ساختگی و همه‌ی بخش‌ها روشن. پیام‌های بعدی همان چیزی است که مشتری می‌بیند:',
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
