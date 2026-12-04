/*
 * فیلدهای مبلغ (input[data-money]):
 *  - فقط عدد: هر کاراکتر دیگر حذف می‌شود؛ رقم فارسی/عربی خودکار انگلیسی می‌شود
 *  - جداکننده‌ی هزارگان هنگام تایپ (1,250,000)
 *  - زیر فیلد، مبلغ به حروف فارسی نوشته می‌شود («یک میلیون و دویست و پنجاه هزار تومان»)
 * واحد: data-unit (اختیاری). سمت سرور جداکننده‌ها حذف می‌شود (ast_money / module_card / donations).
 * بدون هیچ کتابخانه‌ی بیرونی.
 */
(function () {
    var ONES = ['', 'یک', 'دو', 'سه', 'چهار', 'پنج', 'شش', 'هفت', 'هشت', 'نه', 'ده', 'یازده', 'دوازده', 'سیزده', 'چهارده', 'پانزده', 'شانزده', 'هفده', 'هجده', 'نوزده'];
    var TENS = ['', '', 'بیست', 'سی', 'چهل', 'پنجاه', 'شصت', 'هفتاد', 'هشتاد', 'نود'];
    var HUND = ['', 'صد', 'دویست', 'سیصد', 'چهارصد', 'پانصد', 'ششصد', 'هفتصد', 'هشتصد', 'نهصد'];
    var SCALE = ['', 'هزار', 'میلیون', 'میلیارد', 'تریلیون', 'کوادریلیون', 'کوینتیلیون'];

    function three(n) {                      // 0..999 ← حروف
        var out = [], h = Math.floor(n / 100), r = n % 100;
        if (h) out.push(HUND[h]);
        if (r) {
            if (r < 20) out.push(ONES[r]);
            else { out.push(TENS[Math.floor(r / 10)]); if (r % 10) out.push(ONES[r % 10]); }
        }
        return out.join(' و ');
    }

    // رشته‌ی ارقام (تا 21 رقم) ← حروف فارسی
    function words(digits) {
        digits = String(digits).replace(/^0+/, '');
        if (digits === '') return 'صفر';
        if (digits.length > 21) return '';
        var groups = [];
        for (var i = digits.length; i > 0; i -= 3) groups.unshift(parseInt(digits.substring(Math.max(0, i - 3), i), 10));
        var parts = [];
        for (var g = 0; g < groups.length; g++) {
            if (!groups[g]) continue;
            var scale = SCALE[groups.length - 1 - g];
            parts.push(three(groups[g]) + (scale ? ' ' + scale : ''));
        }
        return parts.join(' و ');
    }

    function toAscii(s) {
        return s.replace(/[۰-۹]/g, function (c) { return String(c.charCodeAt(0) - 0x06F0); })
                .replace(/[٠-٩]/g, function (c) { return String(c.charCodeAt(0) - 0x0660); });
    }
    function group(d) { return d.replace(/\B(?=(\d{3})+(?!\d))/g, ','); }

    function setup(inp) {
        if (inp._money) return;
        inp._money = true;
        inp.setAttribute('inputmode', 'numeric');
        inp.setAttribute('autocomplete', 'off');
        inp.style.direction = 'ltr';
        inp.style.textAlign = 'right';
        var out = document.createElement('div');
        out.className = 'money-words';
        out.style.cssText = 'min-height:18px;margin-top:3px;font-size:12px;color:#047857';
        inp.parentNode.insertBefore(out, inp.nextSibling);
        var unit = inp.getAttribute('data-unit') || '';

        function render() {
            var d = toAscii(inp.value).replace(/\D/g, '').replace(/^0+(?=\d)/, '').substring(0, 15);
            // محل مکان‌نما: تعداد رقم‌های قبل از آن حفظ می‌شود
            var pos = inp.selectionStart, before = toAscii(inp.value.substring(0, pos == null ? inp.value.length : pos)).replace(/\D/g, '').length;
            var f = group(d);
            if (inp.value !== f) {
                inp.value = f;
                if (pos != null && document.activeElement === inp) {
                    var n = 0, i = 0;
                    while (i < f.length && n < before) { if (/\d/.test(f.charAt(i))) n++; i++; }
                    try { inp.setSelectionRange(i, i); } catch (e) {}
                }
            }
            out.textContent = d === '' ? '' : (d.replace(/0/g, '') === '' ? 'صفر' : words(d)) + (d !== '' && unit ? ' ' + unit : '');
        }
        inp.addEventListener('input', render);
        inp.addEventListener('blur', render);
        inp.addEventListener('keypress', function (e) {          // کاراکتر غیرعددی اصلا وارد نشود
            if (e.ctrlKey || e.metaKey || e.key.length > 1) return;
            if (!/[0-9۰-۹٠-٩]/.test(e.key)) e.preventDefault();
        });
        render();
    }

    function init(root) {
        Array.prototype.forEach.call((root || document).querySelectorAll('input[data-money]'), setup);
    }
    window.crmMoneyInit = init;
    window.crmMoneyWords = words;
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { init(); });
    else init();
})();
