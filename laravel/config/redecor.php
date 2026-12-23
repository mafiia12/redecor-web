<?php

return [

    // Projects and client logos stay hidden until a current "approved" row exists for them.
    'enforce_approvals' => (bool) env('ENFORCE_APPROVALS', true),

    // Only this host is indexed by search engines. Staging subdomains answer with noindex.
    // A full link typed by mistake (https://www.example.com/) is read as its host name.
    'primary_host' => strtolower(preg_replace('#^\s*(?:https?://)?([^/\s:]+).*$#is', '$1', (string) env('PRIMARY_HOST', 'www.redecorgroup.com'))),

    // Set to false only when https ends at another company's proxy and pages keep redirecting to themselves.
    'force_https' => (bool) env('FORCE_HTTPS', true),

    // Address of the staff ERP. Empty hides the link. The two systems share no accounts, data or files.
    'portal_url' => env('PORTAL_URL', ''),

    'notify_to' => array_values(array_filter(array_map('trim', explode(',', (string) env('ENQUIRY_NOTIFY_TO', ''))))),
    'digest_to' => array_values(array_filter(array_map('trim', explode(',', (string) env('ENQUIRY_DIGEST_TO', ''))))),
    'digest_at' => env('ENQUIRY_DIGEST_AT', '08:30'),

    // Must stay outside the web folder. Empty means storage/app/backups.
    'backup_dir' => env('BACKUP_DIR', ''),

    'clamav_socket' => env('CLAMAV_SOCKET', ''),
    'alert_webhook_url' => env('ALERT_WEBHOOK_URL', ''),
    'health_token' => env('HEALTH_TOKEN', ''),

    'languages' => ['en', 'ar'],
    'countries' => ['eg', 'qa', 'sa'],
    'types' => ['residential', 'hospitality', 'retail', 'office', 'industrial', 'healthcare', 'public', 'education', 'landscape'],
    'stages' => ['concept', 'ongoing', 'completed'],

    'image' => [
        'widths' => [480, 960, 1600, 2400],
        'quality' => 78,
        'max_upload_kb' => 25600,
        'min_gallery_width' => 1600,
        'min_cover_width' => 2400,
        'min_aspect' => 0.5,
        'max_aspect' => 2.4,
    ],

    'attachments' => [
        'max_files' => 3,
        'max_file_mb' => 15,
        'max_total_mb' => 30,
    ],

    'enquiry' => [
        'min_fill_ms' => 2500,
        'per_ip' => 5,
        'tries_per_ip' => 30,
        'per_ip_minutes' => 10,
        'dedupe_minutes' => 30,
        'statuses' => ['new', 'contacted', 'quoted', 'won', 'lost', 'spam'],
        'services' => ['construction', 'fit-out', 'design-technical', 'project-management', 'supply', 'unsure'],
        'methods' => ['phone', 'whatsapp', 'email'],
    ],

    'approval_types' => ['client_permission_to_publish', 'logo_usage_permission', 'photo_rights'],
    'approval_statuses' => ['pending', 'approved', 'rejected', 'revoked'],

    // Named places for photos that do not belong to a project.
    'slots' => [
        'home-hero' => 'الرئيسية: صورة الغلاف الكبيرة (عرضية)',
        'home-hero-mobile' => 'الرئيسية: صورة الغلاف للموبايل (طولية، اختيارية)',
        'projects-hero' => 'صفحة المشاريع: صورة عريضة فوق الأقسام (اختيارية)',
        'about-hero' => 'صفحة من نحن: الصورة الطويلة',
        'about-wide' => 'صفحة من نحن: صورة عرضية',
        'contact-hero' => 'صفحة تواصل معنا: صورة جنب النموذج (اختيارية)',
        'how-we-work-1' => 'طريقة العمل 1: التخطيط والميزانية (التلاتة بيظهروا مع بعض)',
        'how-we-work-2' => 'طريقة العمل 2: التصميم والتطوير',
        'how-we-work-3' => 'طريقة العمل 3: التنفيذ والتسليم',
        'service-supply' => 'قسم المشتريات والتوريد داخل صفحة Fit-out',
        'division-design' => 'أقسامنا: التصميم الداخلي',
        'division-execution' => 'أقسامنا: التنفيذ والتشطيبات',
        'division-contracting' => 'أقسامنا: التعاقدات والتجاري',
        'division-bd' => 'أقسامنا: تطوير الأعمال',
    ],

    'document_max_kb' => 61440,
    'document_slots' => [
        'company-profile' => 'ملف الشركة (PDF)',
    ],

    // Values used until someone edits them in the admin panel (Settings).
    'defaults' => [
        'whatsapp' => '201006602371',
        'show_team' => true,
        'show_stats' => true,
        'stats' => [
            ['value' => '30+', 'label_en' => 'projects delivered', 'label_ar' => 'مشروع', 'confirmed' => true],
            ['value' => '15+', 'label_en' => 'collaborations', 'label_ar' => 'تعاون وشراكة', 'confirmed' => true],
            ['value' => '3', 'label_en' => 'regional bases', 'label_ar' => 'مقرات إقليمية', 'confirmed' => false],
        ],
        'social' => [
            'behance' => 'https://www.behance.net/Redecor',
            'linkedin' => 'https://www.linkedin.com/company/redecorgroup/',
            'facebook' => 'https://www.facebook.com/profile.php?id=61563487254805',
            'instagram' => 'https://www.instagram.com/redecor.egy',
            'tiktok' => 'https://www.tiktok.com/@redecor.egy',
        ],
        'faq' => [],
        'home_pair' => ['project' => null, 'render' => null, 'executed' => null],
    ],
];
