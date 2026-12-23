<?php
// What the installer needs to know about the website. Keep to syntax that PHP 7.2 understands.
return array(
    'id' => 'redecor-web',
    'name' => 'موقع RE DECOR & MORE',
    'folder' => 'redecor-web',
    'accent' => '#9c7a45',
    'php' => '8.3.0',
    'extensions' => array('pdo_mysql', 'mbstring', 'bcmath', 'intl', 'zip', 'gd', 'fileinfo', 'openssl', 'tokenizer', 'ctype', 'xml', 'dom', 'curl', 'iconv'),
    'limits' => array('upload_max_filesize' => '25M', 'post_max_size' => '32M', 'memory_limit' => '256M'),
    'disk_mb' => 700,
    'own_tables' => array('migrations', 'preview_links', 'category_project'),
    'admin' => 'email',
    'password_min' => 12,
    'password_hint' => '12 حرف أو أكتر، ومعاهم رقم أو رمز. من غير اسم الشركة أو الإيميل.',
    'login' => '/admin',
    'after' => array('افتح "الجاهزية" في اللوحة وراجع اللي ناقص قبل النشر.'),
    'secrets' => array('APP_KEY' => 'laravel'),
    'env' => array('APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'LOG_LEVEL' => 'warning', 'MAIL_MAILER' => 'log'),
    'fields' => array(
        array('group' => 'الظهور في جوجل', 'name' => 'primary_host', 'env' => 'PRIMARY_HOST', 'type' => 'text', 'label' => 'الدومين الرسمي', 'default' => 'www.redecorgroup.com', 'wide' => true, 'hint' => 'العنوان ده بس اللي جوجل يفهرسه. لو بتجرّب على Subdomain سيبها زي ما هي، والتجربة مش هتظهر في البحث.'),
        array('group' => 'البريد', 'name' => 'mail_host', 'env' => 'MAIL_HOST', 'type' => 'text', 'label' => 'سيرفر SMTP', 'optional' => true, 'hint' => 'لو فاضي، الطلبات بتتحفظ في اللوحة من غير إشعار بريد. تقدر تكمّله بعدين.'),
        array('group' => 'البريد', 'name' => 'mail_port', 'env' => 'MAIL_PORT', 'type' => 'text', 'label' => 'المنفذ', 'default' => '465', 'optional' => true, 'hint' => '465 أو 587'),
        array('group' => 'البريد', 'name' => 'mail_user', 'env' => 'MAIL_USERNAME', 'type' => 'text', 'label' => 'المستخدم', 'optional' => true),
        array('group' => 'البريد', 'name' => 'mail_pass', 'env' => 'MAIL_PASSWORD', 'type' => 'password', 'label' => 'كلمة السر', 'optional' => true, 'secret' => true),
        array('group' => 'البريد', 'name' => 'notify_to', 'env' => 'ENQUIRY_NOTIFY_TO', 'type' => 'text', 'label' => 'الطلبات الجديدة تتبعت لمين', 'optional' => true, 'wide' => true, 'hint' => 'إيميل أو أكتر، بينهم فاصلة.'),
        array('group' => 'المحتوى', 'name' => 'content', 'type' => 'checkbox', 'default' => true, 'label' => 'حمّل المشاريع والصور ولوجوهات العملاء', 'hint' => 'كلها بتدخل غير منشورة. النشر من اللوحة بعد تسجيل الموافقة على كل مشروع وكل لوجو.'),
    ),
    'env_from' => function ($values, $post) {
        if ($post('mail_host') !== '') {
            $values['MAIL_MAILER'] = 'smtp';
            $values['MAIL_SCHEME'] = $post('mail_port') === '587' ? 'smtp' : 'smtps';
            $values['MAIL_FROM_ADDRESS'] = strpos($post('mail_user'), '@') ? $post('mail_user') : '';
            $values['ENQUIRY_DIGEST_TO'] = $post('notify_to');
        }

        return $values;
    },
    'steps' => array(
        array('label' => 'إنشاء الجداول', 'command' => 'migrate', 'args' => array('--force' => true)),
        array('label' => 'الأقسام والخدمات وبيانات التواصل', 'command' => 'db:seed', 'args' => array('--force' => true)),
        array('label' => 'المشاريع والصور', 'command' => 'redecor:import-content', 'args' => array('--step' => '{n}'), 'repeat' => true, 'when' => 'content'),
        array('label' => 'حساب المدير', 'command' => 'redecor:create-admin', 'args' => array('email' => '{admin_email}', '--name' => '{admin_name}', '--password-env' => 'INSTALL_ADMIN_PASSWORD'), 'admin' => true),
        array('label' => 'تجهيز السرعة', 'command' => 'redecor:warm', 'args' => array()),
    ),
    'update_steps' => array(
        array('label' => 'تنظيف الملفات المؤقتة', 'command' => 'optimize:clear', 'args' => array()),
        array('label' => 'نسخة احتياطية من القاعدة', 'command' => 'redecor:backup', 'args' => array()),
        array('label' => 'الجداول الجديدة', 'command' => 'migrate', 'args' => array('--force' => true)),
        array('label' => 'تجهيز السرعة', 'command' => 'redecor:warm', 'args' => array()),
    ),
    // Opened from the browser at the end. The first one must pass before the installer locks itself.
    'proof' => array(
        array('path' => '/up', 'label' => 'التطبيق شغال', 'expect' => array(200), 'fix' => 'الروابط مش بتوصل للتطبيق. اتأكد إن ملف .htaccess موجود في مجلد الدومين (فعّل Show Hidden Files) وإن mod_rewrite شغال.'),
        array('path' => '/', 'label' => 'الرئيسية بالإنجليزي', 'expect' => array(200), 'fix' => 'راجع storage/logs.'),
        array('path' => '/ar', 'label' => 'الرئيسية بالعربي', 'expect' => array(200), 'has' => 'dir="rtl"', 'fix' => 'راجع storage/logs.'),
        array('path' => '/admin/login', 'label' => 'صفحة دخول اللوحة', 'expect' => array(200), 'fix' => 'راجع storage/logs.'),
        array('path' => '/css/site.css', 'label' => 'ملفات التصميم', 'expect' => array(200), 'fix' => 'مجلد css ناقص من مجلد الدومين.'),
        array('path' => '/.env', 'label' => 'ملف الأسرار محمي', 'expect' => array(403, 404), 'never' => 'APP_KEY=', 'fix' => 'خطر: مجلد النظام مكشوف. انقله برّه مجلد الدومين فورًا وغيّر كلمة سر القاعدة.'),
        array('path' => '/no-such-page', 'label' => 'صفحة الخطأ 404', 'expect' => array(404), 'fix' => 'راجع .htaccess.'),
    ),
);
