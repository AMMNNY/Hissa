<?php

return [
    'url' => env('OLLAMA_URL', 'http://127.0.0.1:11434'),
    'model' => env('OLLAMA_MODEL', 'qwen2.5:3b'),
    'topics' => [
        'overview' => [
            'keywords' => 'hissa|platform|حصة|حصه|المنصة',
            'en' => 'Hissa is a simulated real-estate investment platform. Investors buy whole shares in approved listings. Owners list properties and report rental income or a final sale. Admins review listings and financial requests. JOD amounts use three decimals, and payout rounding allocates spare fils by largest remainder. Returns are not guaranteed.',
            'ar' => 'حصة منصة محاكاة للاستثمار العقاري. يشتري المستثمرون حصصًا كاملة في عقارات معتمدة، ويعرض المالكون عقاراتهم ويسجلون الإيجارات أو البيع النهائي، ويراجع المشرفون الطلبات. تُحسب المبالغ بثلاث خانات عشرية ويخصص التقريب الفلس المتبقي لأكبر البواقي. العوائد غير مضمونة.',
        ],
        'marketplace' => [
            'keywords' => 'marketplace|invest(?:ing|ments?)|propert(?:y|ies)|listings?|fund(?:ed|ing)|estimated returns|عقار|عقارات|العقار|العقارات|استثمر|الاستثمار|السوق|التمويل|المعروض',
            'en' => 'The Marketplace shows approved, open properties. Filters include city, investment type, and price. Funding progress measures the offered shares already sold. Estimated rent, rental yield, or target sale prices are projections. Actual earnings come from paid distributions.',
            'ar' => 'يعرض السوق العقارات المعتمدة والمفتوحة للاستثمار. يمكنك التصفية حسب المدينة ونوع الاستثمار والسعر. يوضح تقدم التمويل نسبة الحصص المباعة من الحصص المعروضة. الإيجار والعائد وسعر البيع المتوقع تقديرات، والأرباح الفعلية تأتي من التوزيعات المدفوعة.',
        ],
        'purchase' => [
            'keywords' => 'buy|buying|purchas(?:e|es|ed|ing)|shares?|oversell|شراء|اشتري|اشتر|حصص|الحصص|اسهم|الاسهم',
            'en' => 'Open an approved property in Marketplace and choose Buy shares. Enter a whole number of available shares. Hissa calculates the total from the listed share price, checks available wallet funds, debits the investor, and credits the owner together. All payments are simulated.',
            'ar' => 'افتح عقارًا معتمدًا في السوق واختر شراء حصص. أدخل عددًا صحيحًا من الحصص المتاحة. تحسب حصة التكلفة من سعر الحصة، وتتحقق من الرصيد المتاح، ثم تخصم من المستثمر وتضيف المبلغ إلى محفظة المالك في عملية واحدة. الدفع محاكاة.',
            'owner' => [
                'en' => 'Investors buy whole shares from your approved, open listing. Each successful simulated purchase credits your wallet. You can see individual purchases and funding progress from My properties.',
                'ar' => 'يشتري المستثمرون حصصًا كاملة من عقارك المعتمد والمفتوح. يُضاف مبلغ كل عملية شراء محاكاة ناجحة إلى محفظتك. يمكنك متابعة المشتريات وتقدم التمويل من عقاراتي.',
            ],
        ],
        'wallet' => [
            'keywords' => 'wallet|balances?|deposit(?:s|ing)?|transactions?|محفظة|المحفظة|رصيد|الرصيد|ايداع|الايداع|معاملات',
            'en' => 'Owners and investors can open Wallet to see their balance, available balance, and transaction history or add a simulated JOD deposit. Available balance excludes funds reserved for pending or approved withdrawals. No bank transfer occurs.',
            'ar' => 'يمكن للمالكين والمستثمرين فتح المحفظة لعرض الرصيد والمتاح وسجل المعاملات أو إضافة إيداع محاكاة بالدينار الأردني. يستثني المتاح المبالغ المحجوزة لطلبات السحب المعلقة أو المعتمدة. لا يحدث تحويل بنكي.',
        ],
        'withdrawal' => [
            'keywords' => 'withdraw(?:al|als|ing)?|سحب|السحب|اسحب',
            'en' => 'In Wallet, request a withdrawal using available funds. Hissa reserves that amount while the request is pending or approved. An admin must approve and process it before the wallet is debited. Rejection releases the reservation. Withdrawals are simulated.',
            'ar' => 'اطلب السحب من المحفظة ضمن الرصيد المتاح. تحجز حصة المبلغ أثناء انتظار المراجعة وبعد الموافقة. يُخصم المبلغ بعد أن يعتمد المشرف الطلب ويعالجه، وعند الرفض يُفك الحجز. السحب محاكاة.',
            'admin' => [
                'en' => 'In Finance → Withdrawals, review pending requests, then process approved requests. Processing debits the wallet once. Rejecting a pending request releases its reserved funds.',
                'ar' => 'في المالية ← السحوبات، راجع الطلبات المعلقة ثم عالج الطلبات المعتمدة. تؤدي المعالجة إلى الخصم مرة واحدة، ويؤدي رفض طلب معلق إلى إلغاء حجزه.',
            ],
        ],
        'rental' => [
            'keywords' => 'rent(?:al|s)?|lease|income|distributions?|earnings|اجار|الايجار|ايجار|التاجير|ارباح|الارباح|التوزيع|توزيع|عائد|العائد',
            'en' => 'Rental payout equals net rent after expenses multiplied by eligible shares divided by total property shares. A purchase qualifies from the first full rental period after purchase, with no daily proration. The owner receives the portion for retained and unsold shares, plus shares bought after the period started. An admin must approve the report before distribution. Payouts can happen before all offered shares sell. Returns are not guaranteed.',
            'ar' => 'يُحسب التوزيع بضرب صافي الإيجار بعد المصاريف في نسبة الحصص المؤهلة إلى إجمالي الحصص. تبدأ الأهلية من أول فترة إيجار كاملة بعد الشراء، دون احتساب يومي. يحصل المالك على نصيب الحصص المحتفظ بها وغير المباعة والحصص التي اشتُريت بعد بدء الفترة. يعتمد المشرف التقرير قبل التوزيع. يمكن الدفع قبل بيع كل الحصص المعروضة، والعوائد غير مضمونة.',
            'owner' => [
                'en' => 'From the rental property in My properties, submit the actual rent, expenses, and reporting dates for review. Rental periods cannot overlap.',
                'ar' => 'من العقار المؤجر في عقاراتي، أرسل الإيجار الفعلي والمصاريف وتواريخ الفترة للمراجعة. لا يجوز تداخل فترات الإيجار.',
            ],
        ],
        'resale' => [
            'keywords' => 'resale|sell(?:ing)?|sales?|proceeds|بيع|البيع|اعادة البيع|حصيلة',
            'en' => 'After approval, an admin runs the distribution of the final sale price minus expenses based on share ownership on the sale date. The owner receives the proceeds for retained and unsold shares. A reported sale blocks new purchases. Distribution closes the property and completes its investments. There is no platform commission. Investors can list eligible shares in the Share market. Listed shares are reserved until sold or cancelled. Secondary trades stop while a final sale is pending or approved.',
            'ar' => 'بعد الموافقة، ينفذ المشرف توزيع سعر البيع النهائي ناقص المصاريف حسب ملكية الحصص في تاريخ البيع. يحصل المالك على نصيب الحصص المحتفظ بها وغير المباعة. يتوقف الشراء عند الإبلاغ عن البيع. بعد التوزيع يُغلق العقار وتكتمل استثماراته. لا توجد عمولة للمنصة. يمكن للمستثمرين عرض حصصهم المؤهلة في سوق الحصص. تُحجز الحصص المعروضة حتى البيع أو الإلغاء، ويتوقف التداول عند انتظار مراجعة البيع النهائي أو الموافقة عليه.',
            'owner' => [
                'en' => 'In My properties, submit the final sale date, actual price, expenses, and proof for the resale listing.',
                'ar' => 'في عقاراتي، أرسل تاريخ البيع النهائي والسعر الفعلي والمصاريف وإثبات البيع للعقار المخصص لإعادة البيع.',
            ],
        ],
        'verification' => [
            'keywords' => 'verif(?:y|ied|ication)|approv(?:e|al|ed)|ownership|documents?|deed|create a listing|list my property|توثيق|التحقق|تحقق|اعتماد|موافقة|الموافقة|وثائق|مستندات|ملكية|الملكية|ادراج',
            'en' => 'Owners add listings and upload ownership documents from My properties. Documents are private to the responsible owner and admins. Admins can approve or reject listings. Only approved, open properties appear in Marketplace. Listings with investment history are locked for editing.',
            'ar' => 'يضيف المالكون العقارات ويرفعون وثائق الملكية من عقاراتي. الوثائق خاصة بالمالك المعني والمشرفين. يستطيع المشرف اعتماد العقار أو رفضه. لا تظهر في السوق إلا العقارات المعتمدة والمفتوحة. لا يمكن تعديل العقارات التي لها سجل استثمار.',
            'admin' => [
                'en' => 'Open Verifications, review the listing and its private ownership documents, then approve or reject the listing. Rejections require a reason.',
                'ar' => 'افتح التحققات، وراجع العقار ووثائق ملكيته الخاصة، ثم اعتمده أو ارفضه. يجب ذكر سبب الرفض.',
            ],
        ],
        'dashboard' => [
            'keywords' => 'dashboards?|portfolios?|charts?|notifications?|لوحة|لوحات|محفظتي|استثماراتي|اشعارات|الاشعارات',
            'en' => 'Portfolio for investors shows wallet balance, invested amounts, actual payouts, and a chart of paid earnings by date. Notifications show relevant account activity.',
            'ar' => 'تعرض صفحة الاستثمارات للمستثمر الرصيد والمبلغ المستثمر والتوزيعات الفعلية ومخطط الأرباح حسب تاريخ الدفع. تعرض الإشعارات نشاط الحساب ذي الصلة.',
            'owner' => [
                'en' => 'My properties shows listing and verification status, funding, investor activity, money raised, and actual earnings. Open a listing to submit rental or sale information. Notifications show relevant account activity.',
                'ar' => 'تعرض عقاراتي حالة العقارات والتحقق منها وتقدم التمويل ونشاط المستثمرين والأموال المجمعة والأرباح الفعلية. افتح العقار لإرسال بيانات الإيجار أو البيع. تعرض الإشعارات نشاط الحساب.',
            ],
            'admin' => [
                'en' => 'Overview shows platform statistics and review queues. Verifications covers listings. Finance covers withdrawals, rental reports, final sales, distributions, and investments. Users is an account directory.',
                'ar' => 'تعرض النظرة العامة إحصاءات المنصة وقوائم المراجعة. التحققات مخصصة للعقارات، والمالية للسحب وتقارير الإيجار والمبيعات والتوزيعات والاستثمارات. صفحة المستخدمين دليل للحسابات.',
            ],
        ],
    ],
];
