<?php
declare(strict_types=1);
namespace Corevia\Auth;

/** Initial English/Arabic/Urdu catalogs. Applications own generated views and can replace their copy. */
final class AuthMessages
{
    public static function catalogs(): array
    {
        static $catalogs = null;
        if ($catalogs !== null) {
            return $catalogs;
        }
        $translations = [
            'Sign in' => ['تسجيل الدخول', 'سائن اِن'],
            'Sign out' => ['تسجيل الخروج', 'سائن آؤٹ'],
            'Create account' => ['إنشاء حساب', 'اکاؤنٹ بنائیں'],
            'Your workspace' => ['مساحة عملك', 'آپ کا ورک اسپیس'],
            'Welcome back.' => ['مرحباً بعودتك.', 'دوبارہ خوش آمدید۔'],
            'Welcome, :name' => ['مرحباً، :name', 'خوش آمدید، :name'],
            'Make it yours.' => ['ابدأ رحلتك.', 'اپنا آغاز کریں۔'],
            'Create your account to open your workspace.' => [
                'أنشئ حسابك لفتح مساحة عملك.',
                'اپنا ورک اسپیس کھولنے کے لیے اکاؤنٹ بنائیں۔'
            ],
            'Sign in to continue building.' => [
                'سجّل الدخول لمتابعة العمل.',
                'کام جاری رکھنے کے لیے سائن اِن کریں۔'
            ],
            'You are signed in as :email.' => [
                'أنت مسجّل الدخول باسم :email.',
                'آپ :email کے طور پر سائن اِن ہیں۔'
            ],
            'Your name' => ['اسمك', 'آپ کا نام'],
            'Email address' => ['البريد الإلكتروني', 'ای میل ایڈریس'],
            'Password' => ['كلمة المرور', 'پاس ورڈ'],
            'Confirm password' => ['تأكيد كلمة المرور', 'پاس ورڈ کی تصدیق'],
            'At least 12 characters, at most 72 bytes.' => [
                '12 حرفاً على الأقل، وبحد أقصى 72 بايت.',
                'کم از کم 12 حروف، زیادہ سے زیادہ 72 بائٹس۔'
            ],
            'Authenticator or recovery code (if enabled)' => [
                'رمز المصادقة أو الاسترداد (إذا كان مفعّلاً)',
                'تصدیقی یا ریکوری کوڈ (اگر فعال ہو)'
            ],
            'Authenticator or recovery code' => [
                'رمز المصادقة أو الاسترداد',
                'تصدیقی یا ریکوری کوڈ'
            ],
            'Remember me for up to 30 days' => [
                'تذكّرني لمدة تصل إلى 30 يوماً',
                'مجھے 30 دن تک یاد رکھیں'
            ],
            'Forgot password?' => ['نسيت كلمة المرور؟', 'پاس ورڈ بھول گئے؟'],
            'New here?' => ['هل أنت جديد هنا؟', 'یہاں نئے ہیں؟'],
            'Already have an account?' => ['لديك حساب بالفعل؟', 'پہلے سے اکاؤنٹ موجود ہے؟'],
            'Already registered? Sign in' => [
                'لديك حساب؟ سجّل الدخول',
                'اکاؤنٹ موجود ہے؟ سائن اِن کریں'
            ],
            'New here? Create an account' => ['جديد هنا؟ أنشئ حساباً', 'نئے ہیں؟ اکاؤنٹ بنائیں'],
            'Continue with :provider' => [
                'المتابعة باستخدام :provider',
                ':provider کے ساتھ جاری رکھیں'
            ],
            'Account settings' => ['إعدادات الحساب', 'اکاؤنٹ کی ترتیبات'],
            'Email verified.' => ['تم تأكيد البريد الإلكتروني.', 'ای میل کی تصدیق ہو گئی۔'],
            'Your email is not verified yet.' => [
                'لم يتم تأكيد بريدك الإلكتروني بعد.',
                'آپ کی ای میل کی ابھی تصدیق نہیں ہوئی۔'
            ],
            'Verify email' => ['تأكيد البريد الإلكتروني', 'ای میل کی تصدیق'],
            'Forgot your password?' => ['هل نسيت كلمة المرور؟', 'کیا آپ پاس ورڈ بھول گئے ہیں؟'],
            'Choose a new password.' => ['اختر كلمة مرور جديدة.', 'نیا پاس ورڈ منتخب کریں۔'],
            'Verify your email.' => ['أكّد بريدك الإلكتروني.', 'اپنی ای میل کی تصدیق کریں۔'],
            'Enter your email to request a recovery link.' => [
                'أدخل بريدك الإلكتروني لطلب رابط استرداد.',
                'ریکوری لنک کے لیے اپنی ای میل درج کریں۔'
            ],
            'Send recovery link' => ['إرسال رابط الاسترداد', 'ریکوری لنک بھیجیں'],
            'New password' => ['كلمة مرور جديدة', 'نیا پاس ورڈ'],
            'Confirm new password' => ['تأكيد كلمة المرور الجديدة', 'نئے پاس ورڈ کی تصدیق'],
            'Update password' => ['تحديث كلمة المرور', 'پاس ورڈ اپ ڈیٹ کریں'],
            'Enable JavaScript to open this link.' => [
                'فعّل JavaScript لفتح هذا الرابط.',
                'یہ لنک کھولنے کے لیے JavaScript فعال کریں۔'
            ],
            'Sign in to the account that requested this link, then open the link again.' => [
                'سجّل الدخول إلى الحساب الذي طلب هذا الرابط، ثم افتحه مجدداً.',
                'اس لنک کی درخواست کرنے والے اکاؤنٹ میں سائن اِن کریں، پھر لنک دوبارہ کھولیں۔'
            ],
            'Your email is verified. Your workspace is ready.' => [
                'تم تأكيد بريدك. مساحة عملك جاهزة.',
                'آپ کی ای میل کی تصدیق ہو گئی ہے۔ ورک اسپیس تیار ہے۔'
            ],
            'Open dashboard' => ['فتح لوحة التحكم', 'ڈیش بورڈ کھولیں'],
            'Confirm the link from your email, or request a new one.' => [
                'أكّد الرابط في بريدك، أو اطلب رابطاً جديداً.',
                'اپنی ای میل کے لنک کی تصدیق کریں، یا نیا لنک مانگیں۔'
            ],
            'Confirm email' => ['تأكيد البريد', 'ای میل کی تصدیق کریں'],
            'Send verification link' => ['إرسال رابط التأكيد', 'تصدیقی لنک بھیجیں'],
            'Back to sign in' => ['العودة لتسجيل الدخول', 'سائن اِن پر واپس جائیں'],
            'Back to dashboard' => ['العودة إلى لوحة التحكم', 'ڈیش بورڈ پر واپس جائیں'],
            'Name' => ['الاسم', 'نام'],
            'Email' => ['البريد الإلكتروني', 'ای میل'],
            'Change name' => ['تغيير الاسم', 'نام تبدیل کریں'],
            'Change email' => ['تغيير البريد الإلكتروني', 'ای میل تبدیل کریں'],
            'Change password' => ['تغيير كلمة المرور', 'پاس ورڈ تبدیل کریں'],
            'Save name' => ['حفظ الاسم', 'نام محفوظ کریں'],
            'Save email' => ['حفظ البريد الإلكتروني', 'ای میل محفوظ کریں'],
            'Save password' => ['حفظ كلمة المرور', 'پاس ورڈ محفوظ کریں'],
            'Current password' => ['كلمة المرور الحالية', 'موجودہ پاس ورڈ'],
            'Authenticator' => ['تطبيق المصادقة', 'تصدیقی ایپ'],
            'Enabled. Each code can be used once.' => [
                'مفعّل. يمكن استخدام كل رمز مرة واحدة.',
                'فعال ہے۔ ہر کوڈ ایک بار استعمال ہوتا ہے۔'
            ],
            'Not enabled. Setup needs an authenticator app.' => [
                'غير مفعّل. يتطلب الإعداد تطبيق مصادقة.',
                'فعال نہیں۔ ترتیب کے لیے تصدیقی ایپ درکار ہے۔'
            ],
            'Authenticator setup is currently unavailable. Contact your administrator.' => [
                'إعداد المصادقة غير متاح حالياً. تواصل مع المسؤول.',
                'تصدیقی ایپ کی ترتیب دستیاب نہیں۔ منتظم سے رابطہ کریں۔'
            ],
            'Start authenticator setup' => ['بدء إعداد المصادقة', 'تصدیقی ایپ کی ترتیب شروع کریں'],
            'Confirm authenticator setup' => [
                'تأكيد إعداد المصادقة',
                'تصدیقی ایپ کی ترتیب کی تصدیق'
            ],
            'Disable authenticator' => ['تعطيل المصادقة', 'تصدیقی ایپ غیر فعال کریں'],
            'Active sessions' => ['الجلسات النشطة', 'فعال سیشن'],
            'Credential and role changes revoke all sessions. Revoking other sessions requires your current password and authenticator if enabled.' => [
                'تُلغي تغييرات بيانات الدخول والأدوار جميع الجلسات. يتطلب إلغاء الجلسات كلمة المرور الحالية ورمز المصادقة إن كان مفعّلاً.',
                'لاگ اِن معلومات یا کردار بدلنے پر تمام سیشن ختم ہوتے ہیں۔ دوسرے سیشن ختم کرنے کے لیے موجودہ پاس ورڈ اور فعال تصدیقی کوڈ درکار ہے۔'
            ],
            'This session' => ['هذه الجلسة', 'یہ سیشن'],
            'Other session' => ['جلسة أخرى', 'دوسرا سیشن'],
            'Expires :time UTC' => ['تنتهي في :time UTC', ':time UTC پر اختتام'],
            'Revoke session' => ['إلغاء الجلسة', 'سیشن ختم کریں'],
            'Link :provider' => ['ربط :provider', ':provider منسلک کریں'],
            'Unlink :provider' => ['إلغاء ربط :provider', ':provider کا ربط ختم کریں'],
            'Delete account' => ['حذف الحساب', 'اکاؤنٹ حذف کریں'],
            'This permanently removes the account and its authentication data. Application resources require your own deletion policy.' => [
                'يُحذف الحساب وبيانات المصادقة نهائياً. تتطلب بيانات التطبيق سياسة حذف منفصلة.',
                'اس سے اکاؤنٹ اور لاگ اِن ڈیٹا مستقل حذف ہوں گے۔ ایپ کے ڈیٹا کے لیے الگ حذف پالیسی درکار ہے۔'
            ],
            'Type DELETE' => ['اكتب DELETE', 'DELETE لکھیں'],
            'Complete provider sign in' => [
                'إكمال تسجيل الدخول عبر المزوّد',
                'فراہم کنندہ کے ذریعے سائن اِن مکمل کریں'
            ],
            'Start again' => ['البدء مجدداً', 'دوبارہ شروع کریں'],
            'Skip to content' => ['انتقل إلى المحتوى', 'مواد پر جائیں'],
            'Language' => ['اللغة', 'زبان'],
            'Theme: system' => ['المظهر: النظام', 'تھیم: سسٹم'],
            'Theme: light' => ['المظهر: فاتح', 'تھیم: روشن'],
            'Theme: dark' => ['المظهر: داكن', 'تھیم: گہرا'],
            'Change color theme' => ['تغيير المظهر', 'رنگ کی تھیم تبدیل کریں'],
            'Back home' => ['الصفحة الرئيسية', 'مرکزی صفحہ'],
            'Built with Corevia.' => ['بُني باستخدام Corevia.', 'Corevia کے ساتھ بنایا گیا۔'],
            'Your next chapter starts here.' => [
                'فصلك القادم يبدأ هنا.',
                'آپ کا اگلا سفر یہاں شروع ہوتا ہے۔'
            ],
            'A space for your work, your ideas and the people you build for.' => [
                'مساحة لعملك وأفكارك والأشخاص الذين تبني من أجلهم.',
                'آپ کے کام، خیالات اور ان لوگوں کے لیے جگہ جن کے لیے آپ بناتے ہیں۔'
            ],
            'Please wait…' => ['يرجى الانتظار…', 'براہ کرم انتظار کریں…'],
            'Loading your workspace…' => [
                'جارٍ تحميل مساحة عملك…',
                'آپ کا ورک اسپیس لوڈ ہو رہا ہے…'
            ],
            'Enable JavaScript to use this React starter.' => [
                'فعّل JavaScript لاستخدام واجهة React.',
                'React اسٹارٹر استعمال کرنے کے لیے JavaScript فعال کریں۔'
            ],
            'Please try again.' => ['يرجى المحاولة مجدداً.', 'براہ کرم دوبارہ کوشش کریں۔'],
            'Unable to open your session.' => ['تعذر فتح جلستك.', 'آپ کا سیشن نہیں کھل سکا۔'],
            'Provider login failed.' => [
                'تعذر تسجيل الدخول عبر المزوّد.',
                'فراہم کنندہ کے ذریعے سائن اِن ناکام رہا۔'
            ],
            'If an account exists, a recovery link has been requested.' => [
                'إذا كان الحساب موجوداً، فقد طُلب رابط استرداد.',
                'اگر اکاؤنٹ موجود ہے تو ریکوری لنک کی درخواست ہو گئی ہے۔'
            ],
            'Passkeys' => ['مفاتيح المرور', 'پاس کیز'],
            'Sign in with a passkey' => ['الدخول بمفتاح مرور', 'پاس کی کے ساتھ سائن اِن'],
            'Add passkey' => ['إضافة مفتاح مرور', 'پاس کی شامل کریں'],
            'Device label' => ['اسم الجهاز', 'ڈیوائس کا نام'],
            'Remove passkey' => ['إزالة مفتاح المرور', 'پاس کی ہٹائیں'],
            'No passkeys enrolled.' => ['لا توجد مفاتيح مرور مسجّلة.', 'کوئی پاس کی درج نہیں ہے۔'],
            'Passkey request was cancelled or unavailable.' => [
                'أُلغي طلب مفتاح المرور أو أنه غير متاح.',
                'پاس کی کی درخواست منسوخ ہو گئی یا دستیاب نہیں۔'
            ],
            'Export account data' => ['تصدير بيانات الحساب', 'اکاؤنٹ کا ڈیٹا برآمد کریں'],
            'Account erasure is processed through the registered application data policies.' => [
                'تُعالج إزالة الحساب وفق سياسات بيانات التطبيق المسجّلة.',
                'اکاؤنٹ کا حذف رجسٹرڈ ایپ ڈیٹا پالیسیوں کے مطابق ہوتا ہے۔'
            ],
            'Erasure reference: :operation' => [
                'مرجع الإزالة: :operation',
                'حذف کا حوالہ: :operation'
            ],
            'Account updated.' => ['تم تحديث الحساب.', 'اکاؤنٹ اپ ڈیٹ ہو گیا۔'],
            'Account deleted.' => ['تم حذف الحساب.', 'اکاؤنٹ حذف ہو گیا۔'],
            'Account erasure requested.' => [
                'تم طلب إزالة بيانات الحساب.',
                'اکاؤنٹ حذف کرنے کی درخواست ہو گئی۔'
            ],
            'Selected sessions revoked.' => [
                'تم إلغاء الجلسات المحددة.',
                'منتخب سیشن ختم کر دیے گئے۔'
            ],
            'Add this secret to your authenticator, then confirm its current code.' => [
                'أضف هذا السر إلى تطبيق المصادقة ثم أكّد الرمز الحالي.',
                'یہ خفیہ کوڈ تصدیقی ایپ میں شامل کریں، پھر موجودہ کوڈ کی تصدیق کریں۔'
            ],
            'Authenticator enabled. Save these recovery codes privately; they are shown once.' => [
                'تم تفعيل المصادقة. احفظ رموز الاسترداد بشكل خاص؛ تظهر مرة واحدة.',
                'تصدیقی ایپ فعال ہو گئی۔ ریکوری کوڈز محفوظ جگہ رکھیں؛ یہ ایک بار دکھائے جاتے ہیں۔'
            ],
            'Authenticator disabled.' => ['تم تعطيل المصادقة.', 'تصدیقی ایپ غیر فعال ہو گئی۔'],
            'Provider unlinked. Sign in again.' => [
                'تم إلغاء ربط المزوّد. سجّل الدخول مجدداً.',
                'فراہم کنندہ کا ربط ختم ہو گیا۔ دوبارہ سائن اِن کریں۔'
            ],
            'Signed in.' => ['تم تسجيل الدخول.', 'سائن اِن ہو گیا۔'],
            'Password updated. Sign in again.' => [
                'تم تحديث كلمة المرور. سجّل الدخول مجدداً.',
                'پاس ورڈ اپ ڈیٹ ہو گیا۔ دوبارہ سائن اِن کریں۔'
            ],
            'A verification link has been requested.' => [
                'تم طلب رابط التأكيد.',
                'تصدیقی لنک کی درخواست ہو گئی۔'
            ],
            'Passkey removed.' => ['تمت إزالة مفتاح المرور.', 'پاس کی ہٹا دی گئی۔'],
            'CREDENTIALS' => [
                'البريد الإلكتروني أو كلمة المرور غير صحيحة.',
                'ای میل یا پاس ورڈ درست نہیں۔'
            ],
            'VALIDATION' => [
                'راجع بيانات النموذج وتعليماته.',
                'فارم کی معلومات اور ہدایات چیک کریں۔'
            ],
            'CSRF' => ['أعد تحميل الصفحة ثم حاول مجدداً.', 'صفحہ دوبارہ لوڈ کریں، پھر کوشش کریں۔'],
            'MFA_REQUIRED' => ['أدخل رمز المصادقة أو الاسترداد.', 'تصدیقی یا ریکوری کوڈ درج کریں۔'],
            'MFA_INVALID' => [
                'رمز المصادقة غير صالح أو استُخدم من قبل.',
                'تصدیقی کوڈ غلط ہے یا پہلے استعمال ہو چکا ہے۔'
            ],
            'RATE_LIMITED' => [
                'محاولات كثيرة. حاول لاحقاً.',
                'کوششیں بہت زیادہ ہیں۔ کچھ دیر بعد کوشش کریں۔'
            ],
            'PASSKEY_FAILED' => [
                'فشل التحقق من مفتاح المرور. ابدأ مجدداً.',
                'پاس کی کی تصدیق ناکام ہوئی۔ دوبارہ شروع کریں۔'
            ],
            'PASSKEY_EXPIRED' => [
                'انتهت مهلة مفتاح المرور. ابدأ مجدداً.',
                'پاس کی کی مہلت ختم ہو گئی۔ دوبارہ شروع کریں۔'
            ]
        ];
        $catalogs = ['en' => [], 'ar' => [], 'ur' => []];
        foreach ($translations as $message => [$ar, $ur]) {
            $catalogs['en'][$message] = $message;
            $catalogs['ar'][$message] = $ar;
            $catalogs['ur'][$message] = $ur;
        }
        // English error codes use actionable text rather than showing internal identifiers.
        $catalogs['en']['CREDENTIALS'] = 'Email or password is incorrect.';
        $catalogs['en']['VALIDATION'] = 'Check the form data and its instructions.';
        $catalogs['en']['CSRF'] = 'Reload the page and try again.';
        $catalogs['en']['MFA_REQUIRED'] = 'Enter an authenticator or recovery code.';
        $catalogs['en']['MFA_INVALID'] = 'Authenticator code is invalid or already used.';
        $catalogs['en']['RATE_LIMITED'] = 'Too many attempts. Try again later.';
        $catalogs['en']['PASSKEY_FAILED'] = 'Passkey verification failed. Start again.';
        $catalogs['en']['PASSKEY_EXPIRED'] = 'Start the passkey ceremony again.';
        return $catalogs;
    }
}
