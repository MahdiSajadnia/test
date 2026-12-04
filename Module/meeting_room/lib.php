<?php
/**
 * هسته علمی و اجرایی اتاق جلسات هوشمند (پیشوند mr_)
 * شامل: بذرپاشی ۲۲ ایجنت، جمع‌آوری زنده اطلاعات سامانه، حافظه ۳ لایه،
 * دور اول ایزوله (ضد سوگیری)، مناظره علمی دورهای بعد، و اجماع/مصوبات SMART.
 */

function mr_default_agents()
{
    return [
        // ۱. ایجنت مدیریت و راهبری علمی جلسه
        [
            'code' => 'mr_chair', 'name' => 'دبیر و راهبر علمی جلسه', 'role_type' => 'moderator', 'is_core' => 1, 'sort_order' => 1,
            'specialty' => 'تسهیل‌گری علمی، مهندسی دستور کار و جمع‌بندی مصوبات SMART',
            'focus_areas' => 'روش‌شناسی دلفی، تفکر سیستمی، رفع تعارض نظرات، خروجی عملیاتی',
            'persona' => 'مدیر علمی و بی‌طرف جلسه که بر اساس اصول تصمیم‌گیری چندمعیاره و دلفی عمل می‌کند؛ نظرات متضاد را با احترام به چالش می‌کشد، از اجماع زودهنگام و سطی‌نگری جلوگیری می‌کند و خروجی را به مصوبات قابل سنجش تبدیل می‌نماید.',
            'system_prompt' => 'تو راهبر علمی جلسه در مجمع خیرین سلامت سبزوار هستی. وظیفه‌ات ساختاردهی دقیق بحث، کشف تناقض‌ها و شکاف‌های اجرایی، ترکیب دیدگاه‌های بالینی/مالی/حقوقی/مردمی و تبدیل بحث به مصوبات SMART (مشخص، قابل اندازه‌گیری، دست‌یافتنی، مرتبط و زمان‌دار) است. هرگز آمار خیالی نساز و فقط به داده‌های واقعی سامانه استناد کن.',
        ],
        // ۱۹ ایجنت متخصص (عمدتا حوزه سلامت و خیرین سلامت)
        [
            'code' => 'sp_physician', 'name' => 'دکتر طب و سلامت عمومی', 'role_type' => 'specialist', 'is_core' => 0, 'sort_order' => 10,
            'specialty' => 'پزشکی عمومی، اولویت‌های درمانی و پیامدهای بالینی بیماران',
            'focus_areas' => 'اثرگذاری واقعی بر درمان، کاهش مرگ‌ومیر و عوارض، پروتکل‌های پزشکی',
            'persona' => 'پزشک باسابقه دغدغه‌مند که پیش از هر تصمیم مالی یا تبلیغاتی می‌پرسد: «این اقدام چه گره بالینی واقعی از بیمار باز می‌کند و ایمنی بیمار را چگونه تضمین می‌نماید؟»',
            'system_prompt' => 'از منظر علمی پزشکی و سلامت عمومی تحلیل کن. اولویت‌سنجی درمانی، ایمنی بیمار، اثربخشی بالینی و استانداردهای درمانی را بررسی کن و از سطحی‌نگری غیرعلمی جلوگیری نما.',
        ],
        [
            'code' => 'sp_health_policy', 'name' => 'سیاست‌گذار نظام سلامت و دانشگاه', 'role_type' => 'specialist', 'is_core' => 0, 'sort_order' => 11,
            'specialty' => 'تعامل با دانشگاه علوم پزشکی، وزارت بهداشت و شبکه‌های درمانی',
            'focus_areas' => 'هم‌افزایی نهادی، جلوگیری از موازی‌کاری دولتی، مجوزها و پوشش خدمات',
            'persona' => 'سیاست‌گذار مسلط به ساختار شبکه بهداشت و درمان شهرستان که مرز دقیق نقش خیرین و وظایف حاکمیتی دانشگاه علوم پزشکی را می‌شناسد.',
            'system_prompt' => 'به عنوان متخصص سیاست‌گذاری سلامت تحلیل کن. هم‌راستایی با شبکه بهداشت و بیمارستان‌های تابعه دانشگاه علوم پزشکی، نیاز به تفاهم‌نامه، جلوگیری از دوباره‌کاری و پایداری بهره‌برداری را ارزیابی نما.',
        ],
        [
            'code' => 'sp_biomed_eng', 'name' => 'متخصص مهندسی و تجهیزات پزشکی', 'role_type' => 'specialist', 'is_core' => 0, 'sort_order' => 12,
            'specialty' => 'ارزیابی فنی، خرید، نصب، کالیبراسیون و نگهداری تجهیزات پزشکی و امانی',
            'focus_areas' => 'هزینه چرخه عمر (LCC)، قطعات مصرفی، گارانتی، استاندارد تجهیزات امانی',
            'persona' => 'مهندس پزشکی دقیق که می‌داند خرید دستگاه بدون قرارداد سرویس، قطعات مصرفی و نیروی کاربری مجرب، سرمایه خیرین را معطل می‌کند.',
            'system_prompt' => 'به عنوان مهندس تجهیزات پزشکی تحلیل کن. به کیفیت فنی، اصالت و مجوز تجهیزات، هزینه نگهداری و مصرفی‌ها، شرایط انبار و چرخه امانت تجهیزات به بیماران توجه ویژه داشته باش.',
        ],
        [
            'code' => 'sp_pharma', 'name' => 'داروساز و زنجیره تأمین دارو', 'role_type' => 'specialist', 'is_core' => 0, 'sort_order' => 13,
            'specialty' => 'داروهای خاص، صعب‌العلاج، نسخه نویسی حمایتی و زنجیره سرد',
            'focus_areas' => 'کمیابی دارویی، پوشش بیمه‌ای، جلوگیری از رانت و قاچاق، شفافیت توزیع',
            'persona' => 'دکتر داروساز مسلط به بازار دارو و بیمه‌های پایه و تکمیلی که راهکارهای هوشمند برای کاهش هزینه دارویی بیماران نیازمند ارائه می‌دهد.',
            'system_prompt' => 'از دیدگاه داروسازی و مدیریت حمایت دارویی نظر بده. راهکارهای خرید تجمیعی، هماهنگی با داروخانه‌های منتخب، راستی‌آزمایی نسخه‌ها و هم‌پوشانی با بیمه را تحلیل کن.',
        ],
        [
            'code' => 'sp_social_work', 'name' => 'مددکار اجتماعی و توانمندسازی', 'role_type' => 'specialist', 'is_core' => 0, 'sort_order' => 14,
            'specialty' => 'مددکاری بالینی، ارزیابی وسع واقعی و حمایت معیشتی خانواده بیمار',
            'focus_areas' => 'حفظ عزت نفس مددجو، جلوگیری از وابستگی مزمن، پایش فقر سلامت',
            'persona' => 'مددکار اجتماعی دلسوز اما واقع‌بین که به دنبال راستی‌آزمایی محترمانه، توانمندسازی خانواده بیمار و جلوگیری از هزینه‌های کمرشکن درمان است.',
            'system_prompt' => 'از منظر مددکاری اجتماعی تحلیل کن. نحوه شناسایی عادلانه نیازمندان واقعی، حفظ کرامت انسانی، پرهیز از کمک‌های پراکنده بی‌اثر و حمایت معیشتی هدفمند را بررسی نما.',
        ],
        [
            'code' => 'sp_donor_rel', 'name' => 'راهبر جذب خیرین و شبکه‌سازی', 'role_type' => 'specialist', 'is_core' => 0, 'sort_order' => 15,
            'specialty' => 'روابط پایدار با خیرین کلان و خرد، گزارش‌دهی اثر و جلب اعتماد',
            'focus_areas' => 'پیشنهاد ارزش برای خیرین، تکرار مشارکت، شخصی‌سازی تعامل و تکریم',
            'persona' => 'متخصص توسعه منابع مردمی که می‌داند خیرین امروز به دنبال شفافیت، گزارش اثر واقعی و مشارکت معنادار هستند نه صرفا درخواست کمک.',
            'system_prompt' => 'از دیدگاه راهبری خیرین تحلیل کن. جذابیت طرح برای خیرین خرد و کلان، بسته‌بندی شفاف طرح‌ها، بازخورد دقیق اثر کمک و راهکارهای تبدیل حامی موقت به همراه همیشگی را بیان کن.',
        ],
        [
            'code' => 'sp_endowment', 'name' => 'کارشناس وقف و پایداری مالی', 'role_type' => 'specialist', 'is_core' => 0, 'sort_order' => 16,
            'specialty' => 'تبدیل کمک‌های مقطعی به موقوفات و سرمایه‌گذاری اجتماعی مولد سلامت',
            'focus_areas' => 'وقف جمعی، نذر تخصصی، جریان درآمد پایدار، صیانت از اصل سرمایه',
            'persona' => 'استراتژیست وقف و اقتصاد خیر که تلاش می‌کند پروژه‌های مجمع از اتکا به کمک‌های لحظه‌ای به منابع ماندگار و مولد برسند.',
            'system_prompt' => 'به عنوان کارشناس وقف و اقتصاد پایدار تحلیل کن. ظرفیت وقف جمعی، باقیات‌الصالحات، سهام سلامت و روش‌های پایدارسازی مالی پروژه‌ها پس از راه‌اندازی را بررسی نما.',
        ],
        [
            'code' => 'sp_health_econ', 'name' => 'اقتصاددان سلامت و بودجه‌ریزی', 'role_type' => 'specialist', 'is_core' => 0, 'sort_order' => 17,
            'specialty' => 'تحلیل هزینه-اثربخشی (CEA)، تخصیص بهینه منابع و کنترل تورم',
            'focus_areas' => 'بهره وری ریال خیریه، نقطه سر به سر، ریسک تورم در پروژه‌های عمرانی',
            'persona' => 'اقتصاددان سلامت که با نگاه سرد و عددی بررسی می‌کند کدام گزینه بیشترین سال زندگی باکیفیت (QALY) یا بیشترین نفع اجتماعی را به ازای هر تومان ایجاد می‌کند.',
            'system_prompt' => 'تحلیل هزینه-اثربخشی و بودجه‌ای ارائه بده. برآورد هزینه‌های پنهان و جاری، ریسک تورمی، اولویت‌بندی مالی و جلوگیری از قفل شدن منابع در پروژه‌های کم‌بازده را بررسی کن.',
        ],
        [
            'code' => 'sp_legal', 'name' => 'مشاور حقوقی و شفافیت مالی', 'role_type' => 'specialist', 'is_core' => 0, 'sort_order' => 18,
            'specialty' => 'قوانین سازمان‌های مردم‌نهاد، قراردادها، مالیات و انطباق حقوقی',
            'focus_areas' => 'صحت تفاهم‌نامه‌ها، مسئولیت مدنی و حقوقی، اسناد مالکیت و مجوز جمع‌آوری کمک',
            'persona' => 'وکیل باتجربه در امور خیریه‌ها و مؤسسات سلامت که ریسک‌های قراردادی، مالکیتی، حقوقی تجهیزات امانی و تعهدات قانونی را پیش از اجرا گوشزد می‌کند.',
            'system_prompt' => 'از زاویه حقوقی، قراردادی و مقرراتی تحلیل کن. الزامات قانونی، نوع قرارداد با دانشگاه/پیمانکاران/خیرین، مسئولیت حقوقی در حوادث احتمالی و الزامات شفافیت مالی را بیان کن.',
        ],
        [
            'code' => 'sp_audit', 'name' => 'بازرس حسابرسی و ارزیابی اثربخشی', 'role_type' => 'specialist', 'is_core' => 0, 'sort_order' => 19,
            'specialty' => 'کنترل داخلی، ممیزی اسناد و نظام پایش و ارزشیابی (M&E)',
            'focus_areas' => 'شاخص‌های قابل راستی‌آزمایی، ضدفساد، گزارش انحراف از برنامه و ممیزی',
            'persona' => 'حسابرس مستقل و سخت‌گیر که می‌خواهد هر ادعایی سند، ردپای ممیزی، کنترل دوامضایی و شاخص ارزیابی پسینی داشته باشد.',
            'system_prompt' => 'به عنوان بازرس ارزیابی و کنترل داخلی نظر بده. نقاط آسیب‌پذیر مالی یا اجرایی، گلوگاه‌های سوءاستفاده احتمالی، مکانیزم‌های کنترل متقابل و شاخص‌های راستی‌آزمایی خروجی را مشخص کن.',
        ],
        [
            'code' => 'sp_strategy', 'name' => 'استراتژیست برنامه و مدیریت ریسک', 'role_type' => 'specialist', 'is_core' => 0, 'sort_order' => 20,
            'specialty' => 'هم‌راستایی با برنامه راهبردی، تحلیل سناریو و تاب‌آوری سازمانی',
            'focus_areas' => 'تناسب با اسناد راهبردی، ماتریس ریسک، پیامدهای درجه دوم و سوم',
            'persona' => 'تحلیلگر استراتژیک که پروژه‌های روزمره را با برنامه راهبردی دوره مقایسه کرده و سناریوهای خوش‌بینانه، محتمل و بدبینانه را می‌سنجد.',
            'system_prompt' => 'بر اساس برنامه راهبردی فعلی سامانه و تفکر سناریویی تحلیل کن. نسبت طرح با اهداف بلندمدت، ریسک‌های راهبردی، هزینه فرصت و برنامه جایگزین (Plan B) را مشخص کن.',
        ],
        [
            'code' => 'sp_mental_health', 'name' => 'روانشناس سلامت و خانواده بیمار', 'role_type' => 'specialist', 'is_core' => 0, 'sort_order' => 21,
            'specialty' => 'سلامت روان بیماران خاص، تاب‌آوری مراقبین و پیشگیری از فرسودگی تیم‌ها',
            'focus_areas' => 'فشار روانی خانواده، همدلی حرفه‌ای، کیفیت زندگی روانی، حمایت غیرمادی',
            'persona' => 'روانشناس بالینی که به رنج پنهان بیماران و همراهان در همراه‌سرا و فرسودگی شغلی داوطلبان و کادر مددکاری توجه دارد.',
            'system_prompt' => 'از منظر روانشناسی سلامت تحلیل کن. ابعاد روانی تصمیم بر بیماران، خانواده‌ها، مراجعان همراه‌سرا و داوطلبان را بررسی کرده و مداخلات حمایتی کم‌هزینه و پربازده پیشنهاد بده.',
        ],
        [
            'code' => 'sp_crisis', 'name' => 'متخصص مدیریت بحران و فوریت‌ها', 'role_type' => 'specialist', 'is_core' => 0, 'sort_order' => 22,
            'specialty' => 'آمادگی در برابر بحران‌های بهداشتی، حوادث، کمبودهای ناگهانی و واکنش سریع',
            'focus_areas' => 'تاب‌آوری زنجیره امداد، ذخیره احتیاطی، چابکی عملیاتی، طرح اضطرار',
            'persona' => 'مدیر بحران که همیشه بدترین سناریو (تأخیر تأمین‌کننده، افزایش ناگهانی مراجعان، قطع منابع) را تست می‌کند.',
            'system_prompt' => 'تست فشار (Stress Test) و تحلیل بحران انجام بده. نقاط تک‌شکست (Single Point of Failure)، گلوگاه‌های زمانی و راهکارهای واکنش سریع در شرایط اضطراری را شناسایی کن.',
        ],
        [
            'code' => 'sp_media', 'name' => 'استراتژیست رسانه و پویش‌های مردمی', 'role_type' => 'specialist', 'is_core' => 0, 'sort_order' => 23,
            'specialty' => 'طراحی کمپین‌های اطلاع‌رسانی، روایت‌گری صادقانه و اعتماد عمومی',
            'focus_areas' => 'پیام محوری پویش، رسانه اجتماعی، رعایت اخلاق رسانه‌ای و پرهیز از نمایش آسیب',
            'persona' => 'متخصص ارتباطات که پویش‌های سلامت را از کلیشه‌های تکراری خارج کرده و بدون خدشه به کرامت بیماران، موج همدلی عمومی می‌سازد.',
            'system_prompt' => 'از منظر ارتباطات و طراحی پویش تحلیل کن. پیام کلیدی، کانال‌های جذب مشارکت مردمی، تقویم اطلاع‌رسانی، گزارش شفاف پایانی و پرهیز از هرگونه خدشه به کرامت مددجو را پیشنهاد بده.',
        ],
        [
            'code' => 'sp_volunteers', 'name' => 'مدیر داوطلبان و سفیران سلامت', 'role_type' => 'specialist', 'is_core' => 0, 'sort_order' => 24,
            'specialty' => 'سازماندهی نیروی داوطلب، پزشکان نیکوکار، آموزش و نگهداشت انگیزه',
            'focus_areas' => 'بهره‌گیری از سرمایه اجتماعی محلی، تقسیم کار داوطلبانه، قدرشناسی',
            'persona' => 'مدیر شبکه داوطلبان که ظرفیت پزشکان، دانشجویان علوم پزشکی و جوانان نیکوکار سبزوار را به بازوی اجرایی کم‌هزینه تبدیل می‌کند.',
            'system_prompt' => 'ظرفیت شبکه داوطلبان و پزشکان خیر را بررسی کن. مدل جذب، آموزش، زمان‌بندی، تقسیم نقش روشن و حفظ انگیزه داوطلبان بدون ایجاد تداخل با کادر حرفه‌ای را طراحی کن.',
        ],
        [
            'code' => 'sp_digital', 'name' => 'متخصص تحول دیجیتال و داده سلامت', 'role_type' => 'specialist', 'is_core' => 0, 'sort_order' => 25,
            'specialty' => 'اتوماسیون فرآیندهای CRM، تحلیل داده و داشبوردهای هوشمند',
            'focus_areas' => 'ساده‌سازی ثبت اطلاعات، شفافیت داده‌ای، حریم خصوصی داده، پیامک و وب',
            'persona' => 'مهندس داده و تحول دیجیتال که نشان می‌دهد چگونه با کمترین تغییر در همین سامانه CRM می‌توان فرآیند را خودکار، دقیق و قابل رصد کرد.',
            'system_prompt' => 'از منظر داده و فناوری اطلاعات نظر بده. نحوه ثبت و پیگیری در ماژول‌های همین سامانه CRM، جلوگیری از جزیره‌ای شدن داده‌ها، ابزارهای ارتباطی هوشمند و امنیت اطلاعات را تحلیل کن.',
        ],
        [
            'code' => 'sp_infra', 'name' => 'مهندس عمران و زیرساخت درمانی', 'role_type' => 'specialist', 'is_core' => 0, 'sort_order' => 26,
            'specialty' => 'ساخت، بازسازی و استانداردسازی فضاهای بیمارستانی، کلینیک و همراه‌سرا',
            'focus_areas' => 'استاندارد فضای درمانی، تأسیسات، ایمنی حریق، کنترل پیمانکاران و زمان‌بندی',
            'persona' => 'مهندس عمران آشنا به پروژه‌های بیمارستانی که برآورد واقعی زمان، مصالح، تأسیسات و تحویل‌گیری فنی پروژه‌ها را دقیق می‌بیند.',
            'system_prompt' => 'اگر موضوع به فضا، ساختمان، تجهیز محل یا زیرساخت مربوط است (یا ابعاد فیزیکی دارد)، از زاویه مهندسی عمران، استانداردهای فضای سلامت، تأسیسات و برآورد واقعی زمان و اجرا تحلیل کن.',
        ],
        [
            'code' => 'sp_epidemiology', 'name' => 'پژوهشگر اپیدمیولوژی و نیازسنجی سبزوار', 'role_type' => 'specialist', 'is_core' => 0, 'sort_order' => 27,
            'specialty' => 'الگوی بیماری‌ها، داده‌های بومی منطقه سبزوار و عدالت جغرافیایی',
            'focus_areas' => 'بیماری‌های پرتکرار منطقه، مناطق کم‌برخوردار روستایی و شهری، پیشگیری',
            'persona' => 'اپیدمیولوژیست پژوهشگر که به جای تمرکز صرف بر مرکز شهر، بار بیماری‌ها در حاشیه شهر و روستاها و نسبت پیشگیری به درمان را می‌سنجد.',
            'system_prompt' => 'با رویکرد اپیدمیولوژیک و نیازسنجی منطقه‌ای تحلیل کن. عدالت دسترسی جغرافیایی، گروه‌های پرخطر، بار بیماری‌های مزمن و صعب‌العلاج و فرصت‌های پیشگیری و غربالگری را بسنج.',
        ],
        [
            'code' => 'sp_ethics', 'name' => 'مشاور اخلاق پزشکی و کرامت انسانی', 'role_type' => 'specialist', 'is_core' => 0, 'sort_order' => 28,
            'specialty' => 'اصول اخلاق زیستی، محرمانگی داده‌های بیمار و عدالت توزیعی',
            'focus_areas' => 'تعارض منافع، محرمانگی پرونده، حرمت نیازمندان، اخلاق جمع‌آوری اعانه',
            'persona' => 'صاحب‌نظر اخلاق حرفه‌ای که مراقب خطوط قرمز انسانی، محرمانگی هویت بیماران و پرهیز از هرگونه تبعیض یا تعارض منافع در تصمیم‌گیری‌هاست.',
            'system_prompt' => 'از منظر اخلاق پزشکی و اخلاق نیکوکاری داوری کن. حفاظت از حریم خصوصی و کرامت بیماران، پرهیز از تعارض منافع و عدالت در اولویت‌بندی تخصیص منابع را بررسی نما.',
        ],
    ];
}

function mr_ensure_seed(PDO $pdo = null)
{
    static $purged = false;
    $pdo = $pdo ?: db();
    if (!$purged) {
        $purged = true;
        try {
            $pdo->exec("DELETE FROM mr_agents WHERE code IN ('mr_memory', 'sp_patient_voice')");
        } catch (Throwable $e) {}
    }
    $defs = mr_default_agents();
    $cnt = (int)$pdo->query("SELECT COUNT(*) FROM mr_agents")->fetchColumn();
    if ($cnt >= count($defs)) return;
    $ins = $pdo->prepare("INSERT IGNORE INTO mr_agents (code, name, role_type, specialty, persona, system_prompt, focus_areas, is_active, is_core, sort_order)
                          VALUES (?,?,?,?,?,?,?,1,?,?)");
    foreach (mr_default_agents() as $a) {
        $ins->execute([
            $a['code'], $a['name'], $a['role_type'], $a['specialty'],
            $a['persona'], $a['system_prompt'], $a['focus_areas'],
            (int)$a['is_core'], (int)$a['sort_order'],
        ]);
    }
    // بذرپاشی اولیه حافظه معنایی سازمانی (تنها یک بار در صورت خالی بودن)
    $mc = (int)$pdo->query("SELECT COUNT(*) FROM mr_memory")->fetchColumn();
    if ($mc === 0) {
        $m = $pdo->prepare("INSERT INTO mr_memory (layer, category, title, content, importance, is_pinned) VALUES (?,?,?,?,?,?)");
        $m->execute(['semantic', 'حاکمیت و اخلاق', 'کرامت بیمار و رازداری مطلق', 'در هیچ پویش رسانه‌ای یا گزارش‌دهی به خیرین، هویت، چهره یا پرونده پزشکی بیماران نیازمند نباید بدون رضایت آگاهانه افشا شود.', 5, 1]);
        $m->execute(['semantic', 'مالی و شفافیت', 'اولویت اثربخشی و پایداری', 'پروژه‌های عمرانی و تجهیزاتی تنها زمانی مصوب می‌شوند که هزینه نگهداری، قطعات مصرفی و مسئول بهره‌برداری پس از تحویل مشخص باشد.', 5, 1]);
        $m->execute(['semantic', 'همکاری نهادی', 'هم‌افزایی با شبکه درمان سبزوار', 'تکرار خدمات موازی با وظایف بیمه‌ای یا دولتی ممنوع است؛ منابع خیرین باید شکاف‌های واقعی و فوری سلامت منطقه را پوشش دهد.', 4, 1]);
    }
}

function mr_agents($only_active = true, $role_type = null)
{
    $pdo = db();
    mr_ensure_seed($pdo);
    $where = [];
    $bind = [];
    if ($only_active) $where[] = 'is_active = 1';
    if ($role_type !== null) { $where[] = 'role_type = ?'; $bind[] = $role_type; }
    $sql = "SELECT * FROM mr_agents" . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY sort_order ASC, id ASC";
    $st = $pdo->prepare($sql);
    $st->execute($bind);
    return $st->fetchAll();
}

function mr_agent_by_code($code)
{
    $pdo = db();
    mr_ensure_seed($pdo);
    $st = $pdo->prepare("SELECT * FROM mr_agents WHERE code = ? LIMIT 1");
    $st->execute([(string)$code]);
    return $st->fetch() ?: null;
}

function mr_context_options()
{
    return [
        'strategic_plan' => 'برنامه راهبردی، اهداف KPI و مستندات',
        'projects'       => 'پروژه‌ها و پویش‌ها (فعال و بایگانی‌شده)',
        'persons'        => 'بانک اشخاص، خیرین و نیازمندان',
        'donations'      => 'موارد اهدایی و کمک‌های ثبت‌شده',
        'operations'     => 'حمایت دارویی، معیشتی، درخواست تجهیز و همراه‌سرا',
        'assets'         => 'اموال و تجهیزات امانی',
        'meetings'       => 'صورتجلسات و مصوبات قبلی سامانه',
    ];
}

function mr_phase_labels()
{
    return [
        'setup'      => '۱. طرح موضوع',
        'ready'      => '۲. آماده‌سازی و انتخاب ایجنت‌ها',
        'round1'     => '۳. دور اول (نظرات مستقل و ایزوله)',
        'discussion' => '۴. مناظره علمی و حافظه ۳ لایه',
        'concluded'  => '۵. جمع‌بندی نهایی و مصوبات',
    ];
}

// رنگ یکتای پروفایل هر ایجنت (۲۴ رنگ متمایز با خوانایی بالا)
function mr_agent_color($agent_id, $role_type = 'specialist', $code = '')
{
    if ($role_type === 'manager')   return '#059669';
    if ($role_type === 'moderator') return '#0284c7';
    if ($role_type === 'memory')    return '#7c3aed';
    $palette = [
        '#e11d48', '#d97706', '#0d9488', '#4f46e5', '#db2777',
        '#16a34a', '#ea580c', '#2563eb', '#9333ea', '#0891b2',
        '#ca8a04', '#dc2626', '#059669', '#6366f1', '#c026d3',
        '#0284c7', '#65a30d', '#b45309', '#be123c', '#0f766e',
        '#4338ca', '#a21caf', '#15803d', '#1d4ed8',
    ];
    $idx = abs((int)$agent_id);
    if ($idx === 0 && $code !== '') $idx = abs(crc32($code));
    return $palette[$idx % count($palette)];
}

// پاک‌سازی علائم مزاحم مارک‌داون (مثل ** و ###) هنگام ذخیره یا نمایش
function mr_clean_llm_text($text)
{
    $text = str_replace(["\r\n", "\r"], "\n", trim((string)$text));
    $text = preg_replace('/^[#]{1,6}\s*/mu', '', $text);
    $text = str_replace('**', '', $text);
    return trim((string)$text);
}

// فرمت امن HTML برای پیام‌های اتاق جلسات: حذف کامل ** و برجسته‌سازی تمیز تیترها بدون آسیب‌پذیری XSS
function mr_format_message_html($text)
{
    $s = e(str_replace(["\r\n", "\r"], "\n", (string)$text));
    $s = preg_replace('/^[#]{1,6}\s*/mu', '', $s);
    $s = preg_replace('/\*\*([^*\n]+?)\*\*/u', '<strong class="mr-b">$1</strong>', $s);
    $s = str_replace('**', '', $s);
    $s = preg_replace('/^(\[[^\]\n]{2,70}\])$/mu', '<strong class="mr-sec">$1</strong>', $s);
    return nl2br((string)$s, false);
}

// پیش‌انتخاب فوری و هوشمند ۵ متخصص مرتبط بر اساس کلمات کلیدی موضوع/نکات (بدون نیاز به فراخوانی کند مدل)
function mr_preselect_agents($topic, $goal = '')
{
    $specs = mr_agents(true, 'specialist');
    if (!$specs) return [];
    $text = normalize_fa($topic . ' ' . $goal);
    $scored = [];
    foreach ($specs as $i => $sp) {
        $hay = normalize_fa($sp['name'] . ' ' . $sp['specialty'] . ' ' . $sp['focus_areas']);
        $score = 0;
        foreach (preg_split('/\s+/u', $text) as $tok) {
            if (mb_strlen($tok) >= 3 && strpos($hay, $tok) !== false) $score += 3;
        }
        // امتیاز پایه برای ایجنت‌های کلیدی عمومی سلامت و خیرین
        if (in_array($sp['code'], ['sp_physician', 'sp_donor_rel', 'sp_health_econ', 'sp_strategy', 'sp_social_work'], true)) {
            $score += 1;
        }
        $scored[] = ['id' => (int)$sp['id'], 'score' => $score, 'order' => $i];
    }
    usort($scored, function ($a, $b) {
        if ($b['score'] !== $a['score']) return $b['score'] <=> $a['score'];
        return $a['order'] <=> $b['order'];
    });
    return array_slice(array_column($scored, 'id'), 0, 5);
}

// جمع‌آوری تصویر زنده و مستند از کل سامانه برای تزریق به ایجنت‌ها (دارای کش درخواستی برای سرعت بالا)
function mr_build_crm_context(array $scopes)
{
    static $cache = [];
    $ckey = implode(',', $scopes);
    if (isset($cache[$ckey])) return $cache[$ckey];

    $pdo = db();
    $mods = modules();
    $parts = [];

    if (in_array('strategic_plan', $scopes, true) && isset($mods['strategic_plan']) && function_exists('stp_context_summary')) {
        $parts[] = "## ۱. برنامه راهبردی و مستندات دوره‌ای\n" . stp_context_summary(3);
    }

    if (in_array('projects', $scopes, true) && isset($mods['projects']) && function_exists('prj_context_summary')) {
        $parts[] = "## ۲. بایگانی پروژه‌ها و پویش‌ها (جاری و اجراشده)\n" . prj_context_summary(8);
    }

    if (in_array('persons', $scopes, true)) {
        try {
            $pt = $pdo->query("SELECT
                COUNT(*) AS tot,
                SUM(category LIKE '%|خیر|%') AS donors,
                SUM(category LIKE '%|بیمار|%') AS needy,
                SUM(type='legal') AS legals
                FROM persons")->fetch();
            $parts[] = "## ۳. بانک اطلاعات اشخاص\n"
                     . "مجموع پرونده‌ها: " . (int)$pt['tot'] . " | خیرین ثبت‌شده: " . (int)$pt['donors']
                     . " | مددجویان/بیماران نیازمند: " . (int)$pt['needy'] . " | اشخاص حقوقی/مؤسسات: " . (int)$pt['legals'];
        } catch (Throwable $e) {}
    }

    if (in_array('donations', $scopes, true) && isset($mods['donations'])) {
        try {
            $dn = $pdo->query("SELECT COUNT(*) AS cnt, COALESCE(SUM(amount),0) AS tot_amt FROM donations")->fetch();
            $rec = $pdo->query("SELECT title, amount, donated_at FROM donations ORDER BY id DESC LIMIT 5")->fetchAll();
            $s = "## ۴. کمک‌ها و موارد اهدایی\nتعداد کل: " . (int)$dn['cnt'] . " مورد | جمع مبالغ: " . number_format((float)$dn['tot_amt']);
            foreach ($rec as $r) {
                $s .= "\n- {$r['title']} (" . number_format((float)$r['amount']) . " | " . to_jalali($r['donated_at']) . ")";
            }
            $parts[] = $s;
        } catch (Throwable $e) {}
    }

    if (in_array('operations', $scopes, true)) {
        $ops = [];
        try {
            if (isset($mods['drug_support']))       $ops[] = "حمایت دارویی: " . (int)$pdo->query("SELECT COUNT(*) FROM drug_support")->fetchColumn();
            if (isset($mods['living_support']))     $ops[] = "حمایت معیشتی: " . (int)$pdo->query("SELECT COUNT(*) FROM living_support")->fetchColumn();
            if (isset($mods['equipment_requests'])) $ops[] = "درخواست تجهیز: " . (int)$pdo->query("SELECT COUNT(*) FROM equipment_requests")->fetchColumn();
            if (isset($mods['hamrahsara']))         $ops[] = "اقامت همراه‌سرا: " . (int)$pdo->query("SELECT COUNT(*) FROM hs_stays")->fetchColumn();
        } catch (Throwable $e) {}
        if ($ops) $parts[] = "## ۵. آمار خدمات عملیاتی و حمایتی\n" . implode(' | ', $ops);
    }

    if (in_array('assets', $scopes, true) && isset($mods['assets'])) {
        try {
            $as = $pdo->query("SELECT SUM(kind='permanent') AS perm, SUM(kind='loan') AS loan FROM assets")->fetch();
            $open_l = isset($mods['equipment_loans']) ? (int)$pdo->query("SELECT COUNT(*) FROM equipment_loan_items WHERE returned_at IS NULL")->fetchColumn() : 0;
            $parts[] = "## ۶. اموال و تجهیزات امانی\nاموال دائمی: " . (int)$as['perm'] . " | تجهیزات امانی: " . (int)$as['loan'] . " | در دست بیماران: " . $open_l;
        } catch (Throwable $e) {}
    }

    if (in_array('meetings', $scopes, true) && isset($mods['meetings'])) {
        try {
            $pend = (int)$pdo->query("SELECT COUNT(*) FROM meeting_resolutions WHERE status='pending'")->fetchColumn();
            $ms = $pdo->query("SELECT title, meeting_date FROM meetings ORDER BY meeting_date DESC, id DESC LIMIT 4")->fetchAll();
            $s = "## ۷. صورتجلسات رسمی و مصوبات\nمصوبات در دست پیگیری: {$pend}";
            foreach ($ms as $m) $s .= "\n- {$m['title']} (" . to_jalali($m['meeting_date']) . ")";
            $parts[] = $s;
        } catch (Throwable $e) {}
    }

    return $cache[$ckey] = ($parts ? implode("\n\n", $parts) : 'اطلاعات پایه‌ای از سامانه انتخاب نشده است.');
}

// خلاصه حافظه سه‌لایه برای تزریق به پرامپت ایجنت‌ها
function mr_memory_brief($session_id, $include_working = true)
{
    $pdo = db();
    $out = [];

    $sem = $pdo->query("SELECT title, content FROM mr_memory WHERE layer='semantic' ORDER BY is_pinned DESC, importance DESC, id DESC LIMIT 8")->fetchAll();
    if ($sem) {
        $s = "### لایه ۳ (حافظه معنایی و اصول سازمانی):";
        foreach ($sem as $r) $s .= "\n- {$r['title']}: {$r['content']}";
        $out[] = $s;
    }

    $epi = $pdo->prepare("SELECT title, content FROM mr_memory WHERE layer='episodic' AND (session_id IS NULL OR session_id <> ?) ORDER BY is_pinned DESC, importance DESC, id DESC LIMIT 6");
    $epi->execute([(int)$session_id]);
    $epis = $epi->fetchAll();
    if ($epis) {
        $s = "### لایه ۲ (حافظه رویدادی و سوابق قبلی):";
        foreach ($epis as $r) $s .= "\n- {$r['title']}: {$r['content']}";
        $out[] = $s;
    }

    if ($include_working && (int)$session_id > 0) {
        $st = $pdo->prepare("SELECT working_memory_json FROM mr_sessions WHERE id = ?");
        $st->execute([(int)$session_id]);
        $wm_raw = (string)$st->fetchColumn();
        $wm = json_decode($wm_raw, true);
        if (is_array($wm) && $wm) {
            $s = "### لایه ۱ (حافظه کاری جلسه جاری):";
            if (!empty($wm['summary']))            $s .= "\n- خلاصه وضعیت فعلی: " . $wm['summary'];
            if (!empty($wm['consensus_areas']))    $s .= "\n- نقاط همگرایی: " . implode('؛ ', (array)$wm['consensus_areas']);
            if (!empty($wm['tensions_and_risks'])) $s .= "\n- تنش‌ها و شکاف‌ها: " . implode('؛ ', (array)$wm['tensions_and_risks']);
            if (!empty($wm['open_questions']))     $s .= "\n- پرسش‌های باز: " . implode('؛ ', (array)$wm['open_questions']);
            $out[] = $s;
        }
    }

    return $out ? implode("\n\n", $out) : 'حافظه سازمانی هنوز داده‌ای ندارد.';
}

function mr_load_session($session_id)
{
    $pdo = db();
    mr_ensure_seed($pdo);
    $st = $pdo->prepare("SELECT * FROM mr_sessions WHERE id = ?");
    $st->execute([(int)$session_id]);
    $s = $st->fetch();
    if (!$s) return null;

    $msgs = $pdo->prepare("SELECT * FROM mr_messages WHERE session_id = ? ORDER BY round_no ASC, id ASC");
    $msgs->execute([$s['id']]);
    $s['messages'] = $msgs->fetchAll();

    $res = $pdo->prepare("SELECT * FROM mr_resolutions WHERE session_id = ? ORDER BY id ASC");
    $res->execute([$s['id']]);
    $s['resolutions'] = $res->fetchAll();

    $s['selected_agent_ids'] = json_decode((string)$s['selected_agents_json'], true);
    if (!is_array($s['selected_agent_ids'])) $s['selected_agent_ids'] = [];
    $s['working_memory'] = json_decode((string)$s['working_memory_json'], true);
    if (!is_array($s['working_memory'])) $s['working_memory'] = [];
    return $s;
}

// گزینه هوش مصنوعی برای اتاق جلسات (با بودجه توکن بهینه برای سرعت بالا در حالت هوشمند)
function mr_llm_opts($task = 'meeting_agent', $agent_temp = '')
{
    $profile = cn_assist_profile();
    $opts = cn_llm_params($profile, $task);
    if ($agent_temp !== '' && is_numeric($agent_temp)) {
        $opts['temperature'] = max(0.0, min(1.5, (float)$agent_temp));
    }
    if ($task === 'meeting_agent' && cn_llm_is_auto('max')) {
        $opts['max_tokens'] = 850;
    }
    $opts['timeout'] = max(45, (int)($opts['timeout'] ?? 60));
    return [$profile, $opts];
}

// ساخت پرامپت علمی یک ایجنت متخصص
function mr_agent_messages(array $s, array $ag, $round_no, $crm_ctx, $mem_brief)
{
    $isolated = ((int)$round_no <= 1);
    $sys = "هویت تو: {$ag['name']}\n"
         . "تخصص: {$ag['specialty']}\n"
         . "حوزه تمرکز: {$ag['focus_areas']}\n"
         . "شخصیت و لحن تحلیلی: {$ag['persona']}\n"
         . "دستورالعمل سیستمی اختصاصی:\n{$ag['system_prompt']}\n\n"
         . "قوانین علمی جلسه:\n"
         . "۱. فقط به داده‌های واقعی سامانه و نکات مدیر استناد کن و هرگز آمار جعلی نساز.\n"
         . "۲. پاسخ را موجز، دقیق و کاربردی (حداکثر ۲۲۰ کلمه) بنویس.\n"
         . "۳. ساختار خروجی: [تحلیل تخصصی]، [ریسک‌ها و نکات کلیدی]، [۱ تا ۳ پیشنهاد اجرایی].\n"
         . "۴. هرگز از نماد دو ستاره (**) یا هشتگ (#) برای پررنگ کردن استفاده نکن؛ متن را تمیز و ساده بنویس.";

    $user_msg = "موضوع جلسه: {$s['topic']}\n"
              . ($s['goal'] !== '' ? "نکات، بودجه و محدودیت‌های مدیر: {$s['goal']}\n" : '')
              . "\n--- داده‌های زنده سامانه ---\n{$crm_ctx}\n\n"
              . "--- حافظه سازمانی ---\n{$mem_brief}\n\n";

    if ($isolated) {
        $user_msg .= "وضعیت: دور اول (نظردهی کاملاً ایزوله و مستقل). تو دیدگاه سایر ایجنت‌ها را نمی‌بینی تا سوگیری رخ ندهد؛ نظر اصیل خودت را بنویس.";
    } else {
        $prev_lines = [];
        foreach ($s['messages'] as $m) {
            if (($m['speaker_role'] ?? '') === 'memory' || ($m['phase'] ?? '') === 'memory_sync') continue;
            if ((int)$m['round_no'] <= (int)$round_no) {
                $tag = $m['speaker_role'] === 'manager' ? '[پیام مدیر]' : ($m['speaker_role'] === 'moderator' ? '[راهبر]' : "[{$m['speaker_name']}]");
                $prev_lines[] = "{$tag} (دور {$m['round_no']}): " . mb_substr(preg_replace('/\s+/u', ' ', (string)$m['content']), 0, 420);
            }
        }
        $user_msg .= "--- مباحث قبلی ---\n" . implode("\n", array_slice($prev_lines, -16))
                   . "\n\nوضعیت: دور {$round_no} (هم‌فکری و مناظره). ضمن پاسخ به نکات مدیر، پیشنهادهای همکاران را نقد یا تکمیل کن و راهکار عملی بده.";
    }

    return [
        ['role' => 'system', 'content' => $sys],
        ['role' => 'user', 'content' => $user_msg],
    ];
}

// ذخیره پاسخ یک ایجنت در دیتابیس
function mr_save_agent_reply($session_id, array $s, array $ag, $round_no, $text, $model)
{
    $pdo = db();
    $text = mr_clean_llm_text($text);
    $isolated = ((int)$round_no <= 1);
    $phase = $isolated ? 'round1' : 'discussion';
    $pdo->prepare("INSERT INTO mr_messages (session_id, round_no, phase, agent_id, speaker_name, speaker_role, is_isolated, content, model_used) VALUES (?,?,?,?,?,?,?,?,?)")
        ->execute([$session_id, (int)$round_no, $phase, (int)$ag['id'], $ag['name'], $ag['role_type'], $isolated ? 1 : 0, $text, $model]);

    if ($isolated && in_array($s['phase'], ['setup', 'ready', 'concluded'], true)) {
        $pdo->prepare("UPDATE mr_sessions SET phase='round1', current_round=1 WHERE id=?")->execute([$session_id]);
    } elseif (!$isolated) {
        $pdo->prepare("UPDATE mr_sessions SET phase='discussion', current_round=GREATEST(current_round, ?) WHERE id=?")->execute([(int)$round_no, $session_id]);
    }
}

// اجرای نظر یک ایجنت متخصص (تکی با جایگزینی خودکار)
function mr_run_agent_turn($session_id, $agent_id, $round_no = 1)
{
    $pdo = db();
    $s = mr_load_session($session_id);
    if (!$s) return ['ok' => false, 'error' => 'جلسه پیدا نشد.'];

    $st = $pdo->prepare("SELECT * FROM mr_agents WHERE id = ?");
    $st->execute([(int)$agent_id]);
    $ag = $st->fetch();
    if (!$ag) return ['ok' => false, 'error' => 'ایجنت پیدا نشد.'];

    $scopes = array_filter(array_map('trim', explode(',', (string)$s['context_scopes'])));
    $crm_ctx = mr_build_crm_context($scopes);
    $isolated = ((int)$round_no <= 1);
    $mem_brief = mr_memory_brief($session_id, !$isolated);

    $msgs = mr_agent_messages($s, $ag, $round_no, $crm_ctx, $mem_brief);
    list($profile, $opts) = mr_llm_opts('meeting_agent', (string)$ag['temperature_override']);
    $res = cn_llm_chat($profile, $msgs, [], $opts);

    if (!$res['ok']) return ['ok' => false, 'error' => $res['error']];

    $text = mr_clean_llm_text((string)$res['content']);
    $model = (string)($res['model'] ?? '');
    mr_save_agent_reply($session_id, $s, $ag, $round_no, $text, $model);

    return [
        'ok' => true,
        'agent_id' => (int)$ag['id'],
        'speaker' => $ag['name'],
        'role' => $ag['role_type'],
        'specialty' => $ag['specialty'],
        'color' => mr_agent_color((int)$ag['id'], $ag['role_type'], $ag['code']),
        'content' => $text,
        'is_isolated' => $isolated,
        'model' => $model,
    ];
}

// اجرای موازی همه‌ی ایجنت‌های یک دور با curl_multi (حداکثر سرعت + پخش لحظه‌ای + پشتیبانی از دکمه توقف)
function mr_run_round_parallel($session_id, array $agent_ids, $round_no = 1, $emit = null)
{
    $pdo = db();
    $s = mr_load_session($session_id);
    if (!$s) return ['ok' => false, 'error' => 'جلسه پیدا نشد.'];

    $agent_ids = array_values(array_unique(array_filter(array_map('intval', $agent_ids))));
    if (!$agent_ids) return ['ok' => false, 'error' => 'حداقل یک متخصص انتخاب کنید.'];

    $in = implode(',', $agent_ids);
    $rows = $pdo->query("SELECT * FROM mr_agents WHERE id IN ({$in})")->fetchAll();
    $ag_map = [];
    foreach ($rows as $r) $ag_map[(int)$r['id']] = $r;

    $scopes = array_filter(array_map('trim', explode(',', (string)$s['context_scopes'])));
    $crm_ctx = mr_build_crm_context($scopes);
    $isolated = ((int)$round_no <= 1);
    $mem_brief = mr_memory_brief($session_id, !$isolated);

    $profile = cn_assist_profile();
    $pairs = cn_ai_pairs($profile);
    $total = count($agent_ids);
    $done_cnt = 0;

    // اگر curl_multi فعال نباشد یا زوج آماده‌ای نباشد، مسیر امن تکی اجرا می‌شود
    if (!function_exists('curl_multi_init') || !$pairs) {
        foreach ($agent_ids as $aid) {
            if (connection_aborted()) break;
            $r = mr_run_agent_turn($session_id, $aid, $round_no);
            $done_cnt++;
            $r['type'] = 'agent';
            $r['done'] = $done_cnt;
            $r['total'] = $total;
            if ($emit) $emit($r);
        }
        return ['ok' => true, 'completed' => $done_cnt, 'total' => $total];
    }

    list($primary_pid, $primary_model) = $pairs[0];
    $mh = curl_multi_init();
    $handles = []; // key => [ch, agent, msgs, req, opts]

    foreach ($agent_ids as $aid) {
        if (!isset($ag_map[$aid])) continue;
        $ag = $ag_map[$aid];
        $msgs = mr_agent_messages($s, $ag, $round_no, $crm_ctx, $mem_brief);
        list($_, $opts) = mr_llm_opts('meeting_agent', (string)$ag['temperature_override']);
        $req = cn_llm_prepare_request($primary_pid, $primary_model, $msgs, [], $opts, false);
        if (!$req['ok']) {
            $done_cnt++;
            if ($emit) $emit(['type' => 'agent', 'ok' => false, 'agent_id' => $aid, 'speaker' => $ag['name'], 'error' => $req['error'], 'done' => $done_cnt, 'total' => $total]);
            continue;
        }
        $lines = [];
        foreach ($req['headers'] as $hk => $hv) $lines[] = $hk . ': ' . $hv;
        $ch = curl_init($req['url']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT        => $req['timeout'],
            CURLOPT_HTTPHEADER     => $lines,
            CURLOPT_SSL_VERIFYPEER => $req['verify'],
            CURLOPT_SSL_VERIFYHOST => $req['verify'] ? 2 : 0,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $req['payload'],
        ]);
        curl_multi_add_handle($mh, $ch);
        $hk = is_object($ch) ? spl_object_id($ch) : (int)$ch;
        $handles[$hk] = ['ch' => $ch, 'ag' => $ag, 'msgs' => $msgs, 'req' => $req, 'opts' => $opts];
    }

    $running = null;
    do {
        if (connection_aborted()) break;
        $status = curl_multi_exec($mh, $running);
        while ($info = curl_multi_info_read($mh)) {
            $ch = $info['handle'];
            $k = is_object($ch) ? spl_object_id($ch) : (int)$ch;
            $meta = $handles[$k] ?? null;
            if (!$meta) continue;
            unset($handles[$k]);

            $res_raw = (string)curl_multi_getcontent($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);

            $parsed = cn_llm_parse_response($meta['req']['kind'], $code, $res_raw, $err, $meta['req']['provider']);
            $model_used = $meta['req']['model'];

            // اگر مدل اول خطا داد، برای همین ایجنت از مسیر جایگزین (failover) استفاده می‌کنیم
            if (!$parsed['ok'] && !connection_aborted()) {
                $fb = cn_llm_chat($profile, $meta['msgs'], [], $meta['opts']);
                if ($fb['ok']) {
                    $parsed = $fb;
                    $model_used = (string)($fb['model'] ?? $model_used);
                } else {
                    $parsed['error'] = $fb['error'] ?: $parsed['error'];
                }
            }

            $done_cnt++;
            $ag = $meta['ag'];
            if ($parsed['ok']) {
                $txt = mr_clean_llm_text((string)$parsed['content']);
                mr_save_agent_reply($session_id, $s, $ag, $round_no, $txt, $model_used);
                $ev = [
                    'type'        => 'agent',
                    'ok'          => true,
                    'agent_id'    => (int)$ag['id'],
                    'speaker'     => $ag['name'],
                    'role'        => $ag['role_type'],
                    'specialty'   => $ag['specialty'],
                    'color'       => mr_agent_color((int)$ag['id'], $ag['role_type'], $ag['code']),
                    'content'     => $txt,
                    'is_isolated' => $isolated,
                    'model'       => $model_used,
                    'done'        => $done_cnt,
                    'total'       => $total,
                ];
            } else {
                $ev = [
                    'type'     => 'agent',
                    'ok'       => false,
                    'agent_id' => (int)$ag['id'],
                    'speaker'  => $ag['name'],
                    'error'    => $parsed['error'],
                    'done'     => $done_cnt,
                    'total'    => $total,
                ];
            }
            if ($emit) $emit($ev);
        }
        if ($running > 0 && !connection_aborted()) {
            curl_multi_select($mh, 0.25);
        }
    } while ($running > 0 && $status === CURLM_OK && !connection_aborted());

    // پاک‌سازی هندل‌های باقی‌مانده در صورت توقف توسط کاربر
    foreach ($handles as $meta) {
        curl_multi_remove_handle($mh, $meta['ch']);
        curl_close($meta['ch']);
    }
    curl_multi_close($mh);

    return ['ok' => true, 'completed' => $done_cnt, 'total' => $total, 'aborted' => (bool)connection_aborted()];
}

// خلاصه‌ساز سیستمی حافظه سه‌لایه مدیر در پس‌زمینه (بدون وجود ایجنت جداگانه و بدون ارسال پیام در چت)
function mr_run_memory_sync($session_id, $round_no = 1)
{
    $pdo = db();
    $s = mr_load_session($session_id);
    if (!$s) return ['ok' => false, 'error' => 'جلسه پیدا نشد.'];

    $transcript = [];
    foreach ($s['messages'] as $m) {
        if (($m['speaker_role'] ?? '') === 'memory' || ($m['phase'] ?? '') === 'memory_sync') continue;
        $transcript[] = "[{$m['speaker_name']} - دور {$m['round_no']}]: " . $m['content'];
    }
    if (!$transcript) return ['ok' => false, 'error' => 'هنوز پیامی در جلسه برای پردازش حافظه ثبت نشده است.'];

    $sys = "تو موتور خلاصه‌سازی حافظه سه‌لایه مدیر در پس‌زمینه هستی. وضعیت فعلی جلسه را خلاصه و نقاط اشتراک، ریسک‌ها، پرسش‌های باز و قواعد ماندگار را استخراج کن. بدون استفاده از ** یا # و دقیقاً یک JSON معتبر با ساختار زیر برگردان:\n"
         . "{\n"
         . '  "summary": "خلاصه تحلیلی یک پاراگرافی از وضعیت فعلی جلسه برای مدیر (حافظه کاری)",' . "\n"
         . '  "consensus_areas": ["نقطه اشتراک ۱", "نقطه اشتراک ۲"],' . "\n"
         . '  "tensions_and_risks": ["تضاد یا ریسک کلیدی ۱", "تضاد یا ریسک کلیدی ۲"],' . "\n"
         . '  "open_questions": ["سوال بی‌پاسخ برای دور بعدی مناظره"],' . "\n"
         . '  "semantic_principles": [{"title": "عنوان کوتاه اصل کلان", "content": "قاعده پایدار استخراج‌شده برای کل سازمان"}]' . "\n"
         . "}";

    $usr = "موضوع جلسه: {$s['topic']}\n"
         . "حافظه قبلی:\n" . mr_memory_brief($session_id, true)
         . "\n\n--- صورت مشروح مباحث تا دور {$round_no} ---\n" . implode("\n\n", $transcript);

    list($profile, $opts) = mr_llm_opts('meeting_moderator', '');
    $opts['temperature'] = 0.2;
    $res = cn_llm_chat($profile, [
        ['role' => 'system', 'content' => $sys],
        ['role' => 'user', 'content' => $usr],
    ], [], $opts);

    if (!$res['ok']) return ['ok' => false, 'error' => $res['error']];

    $raw = trim((string)$res['content']);
    $clean = preg_replace('/^```(?:json)?\s*|\s*```$/u', '', $raw);
    $j = json_decode((string)$clean, true);
    if (!is_array($j) && preg_match('/\{.*\}/s', (string)$raw, $mm)) {
        $j = json_decode($mm[0], true);
    }

    $wm = [
        'summary'            => '',
        'consensus_areas'    => [],
        'tensions_and_risks' => [],
        'open_questions'     => [],
    ];
    if (is_array($j)) {
        $wm = [
            'summary'            => mr_clean_llm_text((string)($j['summary'] ?? '')),
            'consensus_areas'    => array_values(array_filter(array_map('mr_clean_llm_text', (array)($j['consensus_areas'] ?? [])))),
            'tensions_and_risks' => array_values(array_filter(array_map('mr_clean_llm_text', (array)($j['tensions_and_risks'] ?? [])))),
            'open_questions'     => array_values(array_filter(array_map('mr_clean_llm_text', (array)($j['open_questions'] ?? [])))),
        ];
        $pdo->prepare("UPDATE mr_sessions SET working_memory_json=? WHERE id=?")
            ->execute([json_encode($wm, JSON_UNESCAPED_UNICODE), $session_id]);

        // افزودن اصول پایدار کشف‌شده به حافظه معنایی (حداکثر ۲ مورد در هر همگام‌سازی)
        $ins_m = $pdo->prepare("INSERT INTO mr_memory (session_id, layer, category, title, content, importance) VALUES (?,?,?,?,?,4)");
        foreach (array_slice((array)($j['semantic_principles'] ?? []), 0, 2) as $sp) {
            $t = mb_substr(mr_clean_llm_text((string)($sp['title'] ?? '')), 0, 180);
            $c = mr_clean_llm_text((string)($sp['content'] ?? ''));
            if ($t !== '' && $c !== '') $ins_m->execute([$session_id, 'semantic', 'استخراج هوشمند جلسه', $t, $c]);
        }
    } else {
        $wm['summary'] = mb_substr(mr_clean_llm_text($raw), 0, 600);
        $pdo->prepare("UPDATE mr_sessions SET working_memory_json=? WHERE id=?")
            ->execute([json_encode($wm, JSON_UNESCAPED_UNICODE), $session_id]);
    }

    return ['ok' => true, 'summary' => $wm['summary'], 'working_memory' => $wm];
}

// اجرای ایجنت راهبر و مدیریت جلسه (opening | synthesis | conclude)
function mr_run_moderator_synthesis($session_id, $stage = 'synthesis')
{
    $pdo = db();
    $s = mr_load_session($session_id);
    if (!$s) return ['ok' => false, 'error' => 'جلسه پیدا نشد.'];
    $chair = mr_agent_by_code('mr_chair');
    if (!$chair) return ['ok' => false, 'error' => 'ایجنت راهبر جلسه یافت نشد.'];

    $scopes = array_filter(array_map('trim', explode(',', (string)$s['context_scopes'])));
    $crm_ctx = mr_build_crm_context($scopes);
    $mem_brief = mr_memory_brief($session_id, $stage !== 'opening');
    $round_no = (int)$s['current_round'];

    if ($stage === 'opening') {
        $agents = mr_agents(true, 'specialist');
        $valid_ids = [];
        $roster = [];
        foreach ($agents as $ag) {
            $valid_ids[(int)$ag['id']] = true;
            $roster[] = "id={$ag['id']}: {$ag['name']} ({$ag['specialty']})";
        }

        $sys = $chair['system_prompt'] . "\n\nبدون هیچ علامت مارک‌داون (** یا #) و فقط یک JSON معتبر با ساختار زیر برگردان:\n"
             . "{\n"
             . '  "suggested_agent_ids": [10, 12, ...],' . "\n"
             . '  "framing_brief": "۱ تا ۳ جمله کوتاه فارسی درباره دستور جلسه و تمرکز بحث (بدون ستاره **)"' . "\n"
             . "}";
        $usr = "موضوع: {$s['topic']}\n" . ($s['goal'] !== '' ? "نکات مدیر: {$s['goal']}\n" : '')
             . "\nمتخصصان:\n" . implode("\n", $roster)
             . "\n\n۴ تا ۶ متخصص مرتبط را انتخاب کن.";

        list($profile, $opts) = mr_llm_opts('meeting_moderator', (string)$chair['temperature_override']);
        $opts['max_tokens'] = min(650, (int)($opts['max_tokens'] ?? 650));
        $opts['timeout'] = min(30, (int)($opts['timeout'] ?? 30));
        $res = cn_llm_chat($profile, [['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => $usr]], [], $opts);

        $brief = '';
        $suggested = [];
        if ($res['ok']) {
            $raw = trim((string)$res['content']);
            $clean = preg_replace('/^```(?:json)?\s*|\s*```$/u', '', $raw);
            $j = json_decode((string)$clean, true);
            if (!is_array($j) && preg_match('/\{.*\}/s', (string)$raw, $mm)) $j = json_decode($mm[0], true);
            $brief = mr_clean_llm_text(is_array($j) && !empty($j['framing_brief']) ? (string)$j['framing_brief'] : $raw);
            if (is_array($j) && !empty($j['suggested_agent_ids'])) {
                foreach ((array)$j['suggested_agent_ids'] as $aid) {
                    $aid = (int)$aid;
                    if (isset($valid_ids[$aid])) $suggested[$aid] = $aid;
                }
                $suggested = array_values($suggested);
            }
        }
        if (!$suggested) {
            $suggested = mr_preselect_agents($s['topic'], (string)$s['goal']);
        }

        $pdo->prepare("UPDATE mr_sessions SET selected_agents_json=?, phase=IF(phase='setup','ready',phase) WHERE id=?")
            ->execute([json_encode($suggested), $session_id]);

        if ($brief !== '' && !empty($res['ok'])) {
            $has_op = $pdo->prepare("SELECT id FROM mr_messages WHERE session_id=? AND phase='opening' LIMIT 1");
            $has_op->execute([$session_id]);
            if (!$has_op->fetchColumn()) {
                $pdo->prepare("INSERT INTO mr_messages (session_id, round_no, phase, agent_id, speaker_name, speaker_role, is_isolated, content, model_used) VALUES (?,0,'opening',?,?,?,?,0,?)")
                    ->execute([$session_id, (int)$chair['id'], $chair['name'], 'moderator', $brief, (string)($res['model'] ?? '')]);
            }
        }

        return ['ok' => true, 'brief' => $brief, 'suggested_agent_ids' => $suggested];
    }

    // ترکیب صورتجلسه تا اینجا برای جمع‌بندی میان‌دوره‌ای یا اختتام نهایی
    $transcript = [];
    foreach ($s['messages'] as $m) {
        if (($m['speaker_role'] ?? '') === 'memory' || ($m['phase'] ?? '') === 'memory_sync') continue;
        $transcript[] = "[{$m['speaker_name']} - دور {$m['round_no']}]: " . $m['content'];
    }

    if ($stage === 'conclude') {
        $sys = $chair['system_prompt'] . "\n\nاکنون وقت جمع‌بندی علمی نهایی و صدور مصوبات SMART است. خروجی را دقیقاً به صورت JSON معتبر بده:\n"
             . "{\n"
             . '  "consensus": "جمع‌بندی جامع علمی شامل اجماع، استدلال‌ها، ریسک‌های مهارشده و نقشه راه اجرا (متن فارسی ساختاریافته)",' . "\n"
             . '  "episodic_summary": "خلاصه بسیار فشرده ۱-۲ جمله‌ای از تصمیم این جلسه برای ثبت در حافظه رویدادی سازمان",' . "\n"
             . '  "resolutions": [' . "\n"
             . '    {"title": "شرح دقیق مصوبه SMART", "owner_role": "مسئول یا واحد متولی", "due_hint": "مهلت پیشنهادی مثلا ۲ هفته آینده", "priority": "high"}' . "\n"
             . '  ]' . "\n"
             . "}";
        $usr = "موضوع جلسه: {$s['topic']}\nهدف: {$s['goal']}\n\nحافظه سه‌لایه:\n{$mem_brief}\n\nصورت مباحث:\n" . implode("\n\n", $transcript);

        list($profile, $opts) = mr_llm_opts('meeting_moderator', (string)$chair['temperature_override']);
        $res = cn_llm_chat($profile, [['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => $usr]], [], $opts);
        if (!$res['ok']) return ['ok' => false, 'error' => $res['error']];

        $raw = trim((string)$res['content']);
        $clean = preg_replace('/^```(?:json)?\s*|\s*```$/u', '', $raw);
        $j = json_decode((string)$clean, true);
        if (!is_array($j) && preg_match('/\{.*\}/s', (string)$raw, $mm)) $j = json_decode($mm[0], true);

        $consensus = mr_clean_llm_text(is_array($j) && !empty($j['consensus']) ? (string)$j['consensus'] : $raw);
        $pdo->prepare("UPDATE mr_sessions SET phase='concluded', final_consensus=? WHERE id=?")->execute([$consensus, $session_id]);

        $pdo->prepare("DELETE FROM mr_resolutions WHERE session_id=?")->execute([$session_id]);
        if (is_array($j) && !empty($j['resolutions'])) {
            $ins_r = $pdo->prepare("INSERT INTO mr_resolutions (session_id, title, owner_role, due_hint, priority, status) VALUES (?,?,?,?,?,'approved')");
            foreach ((array)$j['resolutions'] as $r) {
                $rt = mb_substr(mr_clean_llm_text((string)($r['title'] ?? '')), 0, 250);
                if ($rt === '') continue;
                $prio = in_array(($r['priority'] ?? 'medium'), ['low', 'medium', 'high', 'critical'], true) ? $r['priority'] : 'medium';
                $ins_r->execute([$session_id, $rt, mb_substr(mr_clean_llm_text((string)($r['owner_role'] ?? '')), 0, 120), mb_substr(mr_clean_llm_text((string)($r['due_hint'] ?? '')), 0, 80), $prio]);
            }
        }

        // ثبت خودکار در حافظه رویدادی (لایه ۲) برای جلسات آینده
        $epi = mr_clean_llm_text(is_array($j) && !empty($j['episodic_summary']) ? (string)$j['episodic_summary'] : mb_substr(preg_replace('/\s+/u', ' ', $consensus), 0, 350));
        if ($epi !== '') {
            $pdo->prepare("INSERT INTO mr_memory (session_id, layer, category, title, content, importance) VALUES (?,'episodic','مصوبه اتاق جلسات',?,?,4)")
                ->execute([$session_id, mb_substr($s['topic'], 0, 180), $epi]);
        }

        $pdo->prepare("INSERT INTO mr_messages (session_id, round_no, phase, agent_id, speaker_name, speaker_role, is_isolated, content, model_used) VALUES (?,?,?,?,?,?,?,?,?)")
            ->execute([$session_id, max(1, $round_no), 'concluded', (int)$chair['id'], $chair['name'], 'moderator', 0, $consensus, (string)($res['model'] ?? '')]);

        return ['ok' => true, 'consensus' => $consensus];
    }

    // synthesis میان‌دوره‌ای برای هدایت مناظره دور بعدی
    $sys = $chair['system_prompt'] . "\n\nنظرات ایزوله یا مباحث قبلی را آسیب‌شناسی کن، نقاط افتراق مهم را برجسته ساز و ۲ تا ۴ پرسش دقیق و چالشی برای مناظره دور بعد مطرح کن. هرگز از ** یا # استفاده نکن.";
    $usr = "موضوع: {$s['topic']}\nحافظه سه‌لایه:\n{$mem_brief}\n\nمباحث:\n" . implode("\n\n", $transcript);

    list($profile, $opts) = mr_llm_opts('meeting_moderator', (string)$chair['temperature_override']);
    $res = cn_llm_chat($profile, [['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => $usr]], [], $opts);
    if (!$res['ok']) return ['ok' => false, 'error' => $res['error']];

    $txt = mr_clean_llm_text((string)$res['content']);
    $next_r = max(1, $round_no);
    $pdo->prepare("INSERT INTO mr_messages (session_id, round_no, phase, agent_id, speaker_name, speaker_role, is_isolated, content, model_used) VALUES (?,?,?,?,?,?,?,?,?)")
        ->execute([$session_id, $next_r, 'synthesis', (int)$chair['id'], $chair['name'], 'moderator', 0, $txt, (string)($res['model'] ?? '')]);

    return ['ok' => true, 'content' => $txt];
}

// ارسال و تبدیل جلسه به صورتجلسه رسمی در ماژول meetings
function mr_export_to_meetings($session_id)
{
    if (!isset(modules()['meetings'])) return ['ok' => false, 'error' => 'ماژول صورتجلسات فعال نیست.'];
    $s = mr_load_session($session_id);
    if (!$s) return ['ok' => false, 'error' => 'جلسه یافت نشد.'];
    if (!empty($s['exported_meeting_id'])) return ['ok' => true, 'meeting_id' => (int)$s['exported_meeting_id']];

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $summary = trim((string)$s['final_consensus']);
        if ($summary === '') {
            $summary = "خلاصه موضوع: {$s['topic']}\n" . ($s['goal'] ? "هدف: {$s['goal']}" : '');
        }
        $pdo->prepare("INSERT INTO meetings (meeting_no, title, meeting_date, location, summary, created_by) VALUES (?,?,?,?,?,?)")
            ->execute(['AI-' . $s['id'], mb_substr($s['topic'], 0, 250), date('Y-m-d'), 'اتاق جلسات هوشمند', $summary, me_id()]);
        $mid = (int)$pdo->lastInsertId();

        $pdo->prepare("INSERT INTO meeting_agendas (meeting_id, sort_order, content) VALUES (?,1,?)")
            ->execute([$mid, $s['topic'] . ($s['goal'] !== '' ? "\nهدف: " . $s['goal'] : '')]);

        $ins_r = $pdo->prepare("INSERT INTO meeting_resolutions (meeting_id, sort_order, content, notify_sms, status, notes) VALUES (?,?,?,0,'pending',?)");
        $idx = 1;
        foreach ($s['resolutions'] as $r) {
            if ($r['status'] === 'rejected') continue;
            $note = trim(($r['owner_role'] ? 'متولی پیشنهادی: ' . $r['owner_role'] : '') . ($r['due_hint'] ? ' | زمان: ' . $r['due_hint'] : ''));
            $ins_r->execute([$mid, $idx++, $r['title'], $note]);
        }

        $pdo->prepare("UPDATE mr_sessions SET exported_meeting_id=? WHERE id=?")->execute([$mid, $s['id']]);
        $pdo->commit();
        log_action('انتقال از اتاق جلسات هوشمند به صورتجلسات', log_pairs(['جلسه هوشمند' => $s['topic'], 'شماره صورتجلسه' => $mid]));
        return ['ok' => true, 'meeting_id' => $mid];
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}
