# دليل التطوير - منظومة التبيان 3.0

## 🔬 التحليل التقني للمحلل الذكي V3

### خوارزمية كشف الأنماط

#### المرحلة 1: تحليل السطر الحالي
```python
def detect_article_pattern(lines, start_index):
    """كشف نمط المادة القانونية"""
    
    # فحص النمط 1: ( مادة X ) العنوان
    pattern1_matches = [
        r'^\(\s*مادة\s+(\d+)\s*\)\s*(.+)$',
        r'^\(\s*المادة\s+(\d+)\s*\)\s*(.+)$',
    ]
    
    # إذا تطابق: return (1, article_num, title)
```

#### المرحلة 2: فحص الأنماط العادية
```python
# النمط 2 أو 3
normal_patterns = [
    r'^مادة\s+(\d+)\s*$',
    r'^المادة\s+(\d+)\s*$',
]

# فحص السطر التالي لتحديد النمط
next_line = lines[start_index + 1]

if is_likely_title(next_line):
    return (2, article_num, None)  # النمط 2
else:
    return (3, article_num, None)  # النمط 3
```

#### معايير تحديد العنوان
عنوان المادة يجب أن يكون:
1. **قصير:** أقل من 100 حرف
2. **لا ينتهي بنقطة أو علامتين**
3. **يتبعه نص أطول:** السطر الثالث أكثر من 50 حرف

### التعامل مع الحالات الخاصة

#### حالة 1: الأبواب والفصول
```python
skip_patterns = [
    r'^الباب\s+',
    r'^الفصل\s+',
    r'^القسم\s+',
]

if is_skip_line(line):
    continue  # تجاهل هذا السطر
```

#### حالة 2: النصوص الطويلة جداً
```python
if len(article_text) > 5:  # تأكد من وجود محتوى
    articles.append({
        'number': article_num,
        'title': article_title,
        'text': article_text,
        'pattern': pattern_type
    })
```

---

## 🗄️ هندسة قاعدة البيانات

### استراتيجية الفهرسة
```sql
-- فهارس لتحسين الأداء
CREATE INDEX idx_articles_law_id ON articles(law_id);
CREATE INDEX idx_articles_number ON articles(article_number);
CREATE INDEX idx_laws_category ON laws(category);
CREATE INDEX idx_articles_pattern ON articles(pattern_type);
```

### البحث النصي الكامل (FTS5)
```sql
-- استخدام FTS5 للبحث السريع
CREATE VIRTUAL TABLE articles_fts USING fts5(
    article_number,
    article_title,
    article_text,
    content=articles,
    tokenize='unicode61'  -- دعم Unicode للعربية
);
```

**مزايا FTS5:**
- بحث سريع جداً حتى في قواعد البيانات الضخمة
- دعم كامل للأحرف العربية
- إمكانية استخراج مقتطفات (Snippets)
- ترتيب النتائج حسب الأهمية

---

## 🎯 أنماط التصميم المستخدمة

### 1. Pattern: Strategy Pattern
**الاستخدام:** كشف أنماط المواد المختلفة

```python
class SmartLegalParserV3:
    def detect_article_pattern(self, lines, start_index):
        # استراتيجية مختلفة لكل نمط
        if matches_pattern_1():
            return handle_pattern_1()
        elif matches_pattern_2():
            return handle_pattern_2()
        else:
            return handle_pattern_3()
```

### 2. Pattern: Factory Pattern
**الاستخدام:** إنشاء كائنات المواد

```python
def create_article(number, title, text, pattern):
    return {
        'number': number,
        'title': title,
        'text': text,
        'pattern': pattern
    }
```

---

## 🚀 تحسينات الأداء

### 1. Lazy Loading للقوانين
```javascript
// تحميل القوانين فقط عند الحاجة
if (tabName === 'tree' && !treeLoaded) {
    loadTreeView();
    treeLoaded = true;
}
```

### 2. Caching في جانب الخادم
```php
// يمكن إضافة تخزين مؤقت للاستعلامات المتكررة
$cache_key = "search_" . md5($search_text);
if ($cached = getCache($cache_key)) {
    return $cached;
}
```

### 3. Batch Processing
```python
# معالجة جميع القوانين دفعة واحدة
for law_data in laws_data:
    articles = parser.extract_articles(law_data['full_text'])
    batch_insert(articles)
```

---

## 🔐 الأمان

### حماية من SQL Injection
```php
// استخدام Prepared Statements دائماً
$stmt = $db->prepare("SELECT * FROM articles WHERE law_id = ?");
$stmt->execute([$law_id]);
```

### تنظيف المدخلات
```php
// تنظيف مدخلات المستخدم
$search_text = htmlspecialchars($_GET['search_text'], ENT_QUOTES, 'UTF-8');
```

### حماية الملفات
```php
// منع الوصول المباشر لملفات Python
# في .htaccess:
<FilesMatch "\.(py|db)$">
    Order allow,deny
    Deny from all
</FilesMatch>
```

---

## 📱 التوافق والاستجابة

### Mobile-First Design
```css
@media (max-width: 768px) {
    .header-content {
        flex-direction: column;
    }
    
    .scroll-to-top {
        bottom: 20px;
        left: 20px;
        width: 50px;
        height: 50px;
    }
}
```

### Progressive Enhancement
```javascript
// التأكد من دعم المتصفح للميزات
if ('scrollBehavior' in document.documentElement.style) {
    window.scrollTo({ top: 0, behavior: 'smooth' });
} else {
    window.scrollTo(0, 0);
}
```

---

## 🧪 الاختبار والتحقق

### اختبار المحلل
```python
# اختبار كشف الأنماط
test_texts = {
    'pattern1': '( مادة 1 ) أصول القانون\nنص المادة...',
    'pattern2': 'مادة 1\nالعنوان\nنص المادة...',
    'pattern3': 'مادة 1\nنص المادة...'
}

for pattern, text in test_texts.items():
    articles = parser.extract_articles(text)
    assert articles[0]['pattern'] == int(pattern[-1])
```

### اختبار واجهة المستخدم
```javascript
// اختبار البحث
async function testSearch() {
    const response = await fetch('?action=search_by_text&search_text=عقد&json=1');
    const results = await response.json();
    console.assert(results.length > 0, 'No results found');
}
```

---

## 📈 القياسات والإحصائيات

### تتبع الأداء
```python
import time

start_time = time.time()
articles = parser.extract_articles(text)
end_time = time.time()

print(f"Processing time: {end_time - start_time:.2f}s")
print(f"Articles per second: {len(articles) / (end_time - start_time):.2f}")
```

### إحصائيات الأنماط
```python
pattern_stats = {1: 0, 2: 0, 3: 0}

for article in articles:
    pattern = article.get('pattern', 0)
    if pattern in pattern_stats:
        pattern_stats[pattern] += 1

print(f"Pattern distribution: {pattern_stats}")
```

---

## 🔄 التحديثات المستقبلية

### مقترحات التطوير
1. **دعم PDF:** استيراد القوانين مباشرة من ملفات PDF
2. **API RESTful:** إنشاء واجهة برمجية للتكامل مع تطبيقات أخرى
3. **التصدير:** تصدير النتائج إلى PDF أو Word
4. **الإشعارات:** تنبيه المستخدمين بالقوانين الجديدة
5. **التعليقات:** إمكانية إضافة تعليقات على المواد

### خارطة الطريق
- **Q1 2025:** إضافة دعم PDF
- **Q2 2025:** إنشاء API RESTful
- **Q3 2025:** تطوير تطبيق موبايل
- **Q4 2025:** إضافة ميزة المقارنة بين القوانين

---

## 🤝 المساهمة

### كيفية المساهمة
1. Fork المشروع
2. أنشئ branch جديد للميزة
3. اختبر التعديلات
4. أرسل Pull Request

### معايير الكود
- **Python:** PEP 8
- **PHP:** PSR-12
- **JavaScript:** ES6+
- **CSS:** BEM Methodology

---

## 📚 مصادر إضافية

### وثائق SQLite FTS5
https://www.sqlite.org/fts5.html

### دليل PHP PDO
https://www.php.net/manual/en/book.pdo.php

### CSS Grid & Flexbox
https://css-tricks.com/snippets/css/complete-guide-grid/

---

**منظومة التبيان 3.0** - دليل التطوير  
المبرمج: الأستاذ المحامي محمود صراب
