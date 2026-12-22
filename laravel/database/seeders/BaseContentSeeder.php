<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Office;
use App\Models\Redirect;
use App\Models\Service;
use App\Models\TeamMember;
use Illuminate\Database\Seeder;

/** Company facts that are the same on every install. Safe to run again: existing rows are left alone. */
class BaseContentSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->categories() as $i => $row) {
            Category::firstOrCreate(['slug' => $row['slug']], $row + ['sort_order' => $i + 1]);
        }
        foreach ($this->services() as $i => $row) {
            Service::firstOrCreate(['slug' => $row['slug']], $row + ['sort_order' => $i + 1]);
        }
        foreach ($this->offices() as $i => $row) {
            Office::firstOrCreate(['country' => $row['country']], $row + ['sort_order' => $i + 1]);
        }
        if (! TeamMember::exists()) {
            foreach ($this->team() as $i => $row) {
                TeamMember::create(array_combine(['name_en', 'name_ar', 'title_en', 'title_ar'], $row) + ['sort_order' => $i + 1]);
            }
        }
        foreach ($this->redirects() as [$from, $to, $note]) {
            Redirect::firstOrCreate(['from_path' => $from], ['to_path' => $to, 'note' => $note]);
        }
    }

    private function categories(): array
    {
        return [
            ['slug' => 'commercial-retail', 'name_en' => 'Commercial & Retail', 'name_ar' => 'تجاري وتجزئة',
                'intro_en' => 'Shops, salons, showrooms and commercial facilities.', 'intro_ar' => 'محلات وصالونات ومعارض ومنشآت تجارية.'],
            ['slug' => 'interior-design', 'name_en' => 'Interior Design', 'name_ar' => 'تصميم داخلي',
                'intro_en' => 'Homes, majlis and interiors designed by our studio.', 'intro_ar' => 'منازل ومجالس ومساحات داخلية من تصميم فريقنا.'],
            ['slug' => 'administrative', 'name_en' => 'Administrative', 'name_ar' => 'إداري',
                'intro_en' => 'Headquarters, bank branches, offices and institutions.', 'intro_ar' => 'مقرات شركات وفروع بنوك ومكاتب ومؤسسات.'],
            ['slug' => 'hospitality', 'name_en' => 'Hospitality', 'name_ar' => 'ضيافة',
                'intro_en' => 'Cafés, restaurants and hotels.', 'intro_ar' => 'كافيهات ومطاعم وفنادق.'],
        ];
    }

    private function services(): array
    {
        return [
            [
                'slug' => 'construction', 'name_en' => 'Construction', 'name_ar' => 'الإنشاءات',
                'tagline_en' => 'Built with precision.', 'tagline_ar' => 'تُنفَّذ بدقة.',
                'body_en' => 'New construction and renovation, run by our own site teams. We manage fast-track and complex projects without letting go of the finish.',
                'body_ar' => 'إنشاءات جديدة وأعمال تجديد يديرها فريق الموقع لدينا. ندير المشاريع السريعة والمعقدة مع الحفاظ على جودة التشطيب.',
                'sections' => [],
            ],
            [
                'slug' => 'fit-out', 'name_en' => 'Fit-out', 'name_ar' => 'التشطيب والتجهيز',
                'tagline_en' => 'Crafted to perfection.', 'tagline_ar' => 'مصنوعة بإتقان.',
                'body_en' => 'Complete fit-out execution, from site preparation to final handover. We turn approved drawings into a finished space, on time and within budget.',
                'body_ar' => 'تنفيذ كامل لأعمال التشطيب والتجهيز، من تحضير الموقع حتى التسليم النهائي. نحوّل الرسومات المعتمدة إلى مساحة مكتملة في موعدها وضمن ميزانيتها.',
                'sections' => [
                    ['anchor' => 'included', 'title_en' => 'What is included', 'title_ar' => 'ما تشمله الخدمة',
                        'text_en' => 'Everything between the approved drawings and a finished space.', 'text_ar' => 'كل ما بين الرسومات المعتمدة والمساحة المكتملة.',
                        'items' => $this->items([
                            ['Ceilings and partitions', 'Gypsum ceilings, bulkheads and partitions, including lighting coves.', 'الأسقف والقواطيع', 'أسقف جبس وبيوت ستائر وقواطيع، بما فيها كرانيش الإضاءة.'],
                            ['Flooring', 'Marble, porcelain, timber and other floor finishes, laid and finished on site.', 'الأرضيات', 'رخام وبورسلين وخشب وتشطيبات أرضيات أخرى، تُركَّب وتُشطَّب في الموقع.'],
                            ['Wall finishes', 'Paint, wallpaper, cladding and decorative wall treatments.', 'تشطيب الحوائط', 'دهانات وورق حائط وكسوات ومعالجات زخرفية للحوائط.'],
                            ['Joinery and doors', 'Wardrobes, kitchens, panelling and doors made to the approved design.', 'النجارة والأبواب', 'دواليب ومطابخ وتكسيات وأبواب تُصنع وفق التصميم المعتمد.'],
                            ['Services coordination', 'Lighting, power and plumbing points coordinated with the finishes.', 'تنسيق الأعمال الفنية', 'نقاط الإضاءة والكهرباء والسباكة منسّقة مع التشطيبات.'],
                            ['Snagging and handover', 'A final inspection and corrections before the space is handed over.', 'المعاينة والتسليم', 'فحص نهائي وتصحيحات قبل تسليم المساحة.'],
                        ])],
                    ['anchor' => 'supply', 'title_en' => 'Procurement and supply', 'title_ar' => 'المشتريات والتوريد',
                        'text_en' => 'Quality in every selection. Take it with the fit-out, or on its own.', 'text_ar' => 'الجودة في كل اختيار. مع أعمال التشطيب، أو كخدمة مستقلة.',
                        'items' => $this->items([
                            ['Materials', 'Finishing materials sourced to the approved specification.', 'الخامات', 'خامات تشطيب تُورَّد وفق المواصفات المعتمدة.'],
                            ['Fixtures', 'Lighting, sanitary ware and fittings selected with the design.', 'التجهيزات', 'إضاءة وأدوات صحية وتركيبات تُختار مع التصميم.'],
                            ['Furniture', 'Furniture sourced to suit the space and the scheme.', 'الأثاث', 'أثاث يُورَّد بما يناسب المساحة والتصميم.'],
                            ['Quantities and sourcing', 'Quantities and suppliers agreed before ordering.', 'الكميات والتوريد', 'الكميات والموردون يُتفق عليهم قبل الطلب.'],
                            ['Delivery to site', 'Deliveries scheduled around site progress.', 'التسليم إلى الموقع', 'جدولة التوريدات وفق تقدم العمل في الموقع.'],
                            ['Samples and approvals', 'Samples reviewed and approved before supply.', 'العينات والاعتماد', 'مراجعة العينات واعتمادها قبل التوريد.'],
                        ])],
                ],
            ],
            [
                'slug' => 'design-technical', 'name_en' => 'Design & Technical', 'name_ar' => 'التصميم والأعمال الفنية',
                'tagline_en' => 'Drawn so it can be built.', 'tagline_ar' => 'رسومات قابلة للتنفيذ.',
                'body_en' => 'Interior and exterior design, and the technical drawings behind it. One studio takes the idea from the first layout to the set the site works from.',
                'body_ar' => 'تصميم داخلي وخارجي والرسومات الفنية وراءه. استوديو واحد يأخذ الفكرة من أول توزيع حتى الرسومات التي يعمل بها الموقع.',
                'sections' => [
                    ['anchor' => 'included', 'title_en' => 'What is included', 'title_ar' => 'ما تشمله الخدمة', 'text_en' => '', 'text_ar' => '',
                        'items' => $this->items([
                            ['Interior and exterior design', 'Layouts, materials, lighting and furniture, developed into one clear concept.', 'التصميم الداخلي والخارجي', 'توزيع وخامات وإضاءة وأثاث في فكرة واحدة واضحة.'],
                            ['3D visualisation', 'Realistic views of materials, lighting and finishes before anything is built.', 'التصور ثلاثي الأبعاد', 'مشاهد واقعية للخامات والإضاءة والتشطيبات قبل التنفيذ.'],
                            ['Shop drawings and detailed plans', 'Precise drawings that turn the design into clear instructions for the site.', 'الرسومات التنفيذية', 'رسومات دقيقة تحوّل التصميم إلى تعليمات واضحة للموقع.'],
                            ['BIM', 'Design, coordination and documentation in one 3D model, with clashes found early.', 'نمذجة معلومات البناء BIM', 'التصميم والتنسيق والتوثيق في نموذج واحد، مع كشف التعارضات مبكرًا.'],
                            ['Back office support', 'Technical drawing and documentation support for contractors and design offices.', 'الدعم الفني للمكاتب', 'دعم بالرسومات والمستندات الفنية للمقاولين ومكاتب التصميم.'],
                            ['Furnishing', 'Furniture selection that completes the design.', 'الفرش', 'اختيار أثاث يكمّل التصميم.'],
                        ])],
                ],
            ],
            [
                'slug' => 'project-management', 'name_en' => 'Project Management', 'name_ar' => 'إدارة المشاريع',
                'tagline_en' => 'Seamless from start to finish.', 'tagline_ar' => 'بسلاسة من البداية إلى النهاية.',
                'body_en' => 'One team keeps the scope, the budget and the programme aligned, so the project runs on time and within cost.',
                'body_ar' => 'فريق واحد يحافظ على اتساق النطاق والميزانية والجدول الزمني، ليسير المشروع في موعده وضمن تكلفته.',
                'sections' => [
                    ['anchor' => 'included', 'title_en' => 'What is included', 'title_ar' => 'ما تشمله الخدمة', 'text_en' => '', 'text_ar' => '',
                        'items' => $this->items([
                            ['Tender pricing and BOQ', 'Quantities and prices set out clearly before you commit.', 'تسعير المناقصات والمقايسات', 'كميات وأسعار واضحة قبل أن تلتزم.'],
                            ['Subcontracts', 'Subcontractors agreed, coordinated and followed up.', 'عقود المقاولين', 'الاتفاق مع المقاولين وتنسيقهم ومتابعتهم.'],
                            ['Cost control', 'Spending tracked against the agreed budget.', 'التحكم في التكلفة', 'متابعة الصرف مقابل الميزانية المتفق عليها.'],
                            ['Site supervision', 'Daily supervision against the approved drawings.', 'الإشراف في الموقع', 'إشراف يومي وفق الرسومات المعتمدة.'],
                        ])],
                ],
            ],
        ];
    }

    private function items(array $rows): array
    {
        return array_map(fn ($r) => array_combine(['title_en', 'text_en', 'title_ar', 'text_ar'], $r), $rows);
    }

    private function offices(): array
    {
        $number = '+20 10 06602371';

        return [
            ['country' => 'eg', 'address_en' => "14 Abdel Qawy Ahmed St., off Shehab St.\nMohandessin, Giza, Egypt",
                'address_ar' => "١٤ شارع عبد القوي أحمد، متفرع من شارع شهاب\nالمهندسين، الجيزة، مصر",
                'phone' => $number, 'whatsapp' => $number, 'email' => 'info@redecorgroup.com',
                'maps_url' => 'https://www.google.com/maps?q=30.057389,31.199167', 'is_visible' => true],
            // Address still unknown: it stays hidden until someone completes it.
            ['country' => 'qa', 'address_en' => '', 'address_ar' => '', 'is_visible' => false],
        ];
    }

    private function team(): array
    {
        return [
            ['Eng. Mohamed Hussien', 'م. محمد حسين', 'Chief Executive Officer', 'الرئيس التنفيذي'],
            ['Eng. Gamal Eissa', 'م. جمال عيسى', 'Chief Design Officer', 'رئيس قطاع التصميم'],
            ['Eng. Ahmed Essam', 'م. أحمد عصام', 'Commercial Director', 'المدير التجاري'],
            ['Eng. Ahmed Elkafrawy', 'م. أحمد الكفراوي', 'Business Development Manager', 'مدير تطوير الأعمال'],
        ];
    }

    /** Addresses of the previous versions of the site. */
    private function redirects(): array
    {
        $rows = [];
        foreach (['', '/ar'] as $p) {
            $rows[] = ["{$p}/services/contracting", "{$p}/services/construction", 'v1'];
            $rows[] = ["{$p}/services/fitout", "{$p}/services/fit-out", 'v1'];
            $rows[] = ["{$p}/services/supply", "{$p}/services/fit-out#supply", 'v1: merged into Fit-out'];
            $rows[] = ["{$p}/service", "{$p}/services", 'old live site'];
            $rows[] = ["{$p}/client", "{$p}/clients", 'old live site'];
            $rows[] = ["{$p}/our-clients", "{$p}/clients", 'common address'];
            $rows[] = ["{$p}/contact-us", "{$p}/contact", 'common address'];
            $rows[] = ["{$p}/about-us", "{$p}/about", 'common address'];
        }
        $rows[] = ['/home', '/', 'old live site'];
        $rows[] = ['/index.html', '/', 'old live site'];
        $rows[] = ['/en', '/', 'common address'];

        return $rows;
    }
}
