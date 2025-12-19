#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
المحلل الذكي المطور للمواد القانونية - الإصدار 4.0
محسّن خصيصاً حسب متطلبات الأستاذ المحامي محمود صراب
يدعم استخراج دقيق للأنماط الثلاثة مع تحليل عميق للنصوص

الأنماط المدعومة:
1. النمط الأول: رقم المادة + العنوان (في نفس السطر)
   مثال: مادة 1 - العنوان
   
2. النمط الثاني: رقم المادة في سطر، العنوان في سطر تالٍ، ثم النص
   مثال: 
   مادة 1
   العنوان
   النص...
   
3. النمط الثالث: رقم المادة ثم النص مباشرة (بدون عنوان)
   مثال:
   مادة 1
   النص مباشرة...
"""

import re
import sqlite3
from pathlib import Path
from typing import Dict, List, Tuple, Optional
import sys

class IntelligentLegalParser:
    """محلل ذكي متقدم للنصوص القانونية"""
    
    def __init__(self):
        # الكلمات المفتاحية التي يجب تجاهلها (الأبواب والفصول)
        self.skip_patterns = [
            r'^الباب\s+',
            r'^الفصل\s+',
            r'^القسم\s+',
            r'^الجزء\s+',
            r'^الكتاب\s+',
            r'^الفرع\s+',
            r'^فهرس',
            r'^المحتويات',
            r'^جدول',
            r'^الملحق',
        ]
        
        # أنماط رقم المادة
        self.article_number_patterns = [
            # مع أقواس
            r'^\(\s*مادة\s+(\d+)\s*\)',
            r'^\(\s*المادة\s+(\d+)\s*\)',
            r'^مادة\s+\(\s*(\d+)\s*\)',
            r'^المادة\s+\(\s*(\d+)\s*\)',
            # بدون أقواس
            r'^مادة\s+(\d+)',
            r'^المادة\s+(\d+)',
            r'^مادة\s*:\s*(\d+)',
            r'^المادة\s*:\s*(\d+)',
            # أنماط مختصرة
            r'^م\s+(\d+)',
            r'^م\.\s*(\d+)',
        ]
    
    def is_skip_line(self, line: str) -> bool:
        """تحقق إذا كان السطر يجب تجاهله (باب أو فصل)"""
        line = line.strip()
        if not line:
            return True
        for pattern in self.skip_patterns:
            if re.match(pattern, line, re.IGNORECASE):
                return True
        return False
    
    def extract_article_number(self, line: str) -> Optional[str]:
        """استخراج رقم المادة من السطر"""
        line = line.strip()
        for pattern in self.article_number_patterns:
            match = re.match(pattern, line, re.IGNORECASE)
            if match:
                return match.group(1)
        return None
    
    def is_article_start(self, line: str) -> bool:
        """التحقق من أن السطر بداية مادة"""
        return self.extract_article_number(line) is not None
    
    def is_likely_title(self, line: str, next_line: Optional[str] = None) -> bool:
        """
        تحديد ذكي: هل السطر عنوان أم نص المادة؟
        
        معايير العنوان:
        - قصير نسبياً (أقل من 120 حرف)
        - لا ينتهي بنقطة أو فاصلة منقوطة
        - لا يحتوي على جمل طويلة
        - السطر التالي أطول منه (إذا وُجد)
        """
        line = line.strip()
        
        if not line:
            return False
        
        # تجاهل الأبواب والفصول
        if self.is_skip_line(line):
            return False
        
        # إذا كان بداية مادة جديدة، ليس عنواناً
        if self.is_article_start(line):
            return False
        
        # المعيار 1: الطول
        if len(line) > 120:
            return False
        
        # المعيار 2: النهاية
        if line.endswith('.') or line.endswith('،') or line.endswith(';'):
            return False
        
        # المعيار 3: القصر الشديد قد يكون عنوان
        if len(line) < 80:
            # إذا كان هناك سطر تالٍ أطول، فهذا عنوان
            if next_line:
                next_line = next_line.strip()
                if next_line and len(next_line) > len(line) * 1.2:
                    return True
            
            # إذا كان قصير جداً (أقل من 50 حرف)
            if len(line) < 50:
                return True
        
        # المعيار 4: وجود كلمات مفتاحية دالة على العناوين
        title_keywords = ['تعريف', 'نطاق', 'شروط', 'أحكام', 'استثناء', 'حالة']
        for keyword in title_keywords:
            if line.startswith(keyword):
                return True
        
        return False
    
    def extract_article_with_inline_title(self, line: str) -> Tuple[Optional[str], Optional[str]]:
        """
        استخراج رقم المادة والعنوان من نفس السطر
        النمط: مادة 1 - العنوان
              مادة 1: العنوان
              ( مادة 1 ) العنوان
        """
        line = line.strip()
        
        # نمط 1: مادة X - العنوان أو : العنوان
        patterns = [
            r'^\(\s*مادة\s+(\d+)\s*\)\s*(.+)$',
            r'^\(\s*المادة\s+(\d+)\s*\)\s*(.+)$',
            r'^مادة\s+(\d+)\s*[-:]\s*(.+)$',
            r'^المادة\s+(\d+)\s*[-:]\s*(.+)$',
            r'^مادة\s+\(\s*(\d+)\s*\)\s*(.+)$',
            r'^المادة\s+\(\s*(\d+)\s*\)\s*(.+)$',
        ]
        
        for pattern in patterns:
            match = re.match(pattern, line, re.IGNORECASE)
            if match:
                article_num = match.group(1)
                title = match.group(2).strip()
                # التأكد من أن العنوان ليس فارغاً
                if title and len(title) > 2:
                    return article_num, title
        
        return None, None
    
    def extract_articles(self, text: str, law_name: str = "") -> List[Dict]:
        """
        استخراج المواد القانونية بذكاء متقدم
        
        Returns:
            قائمة بالمواد، كل مادة عبارة عن dict يحتوي على:
            - number: رقم المادة
            - title: عنوان المادة (قد يكون فارغاً)
            - text: نص المادة
            - pattern: نوع النمط (1، 2، أو 3)
        """
        articles = []
        
        # تنظيف النص
        text = text.replace('\r\n', '\n').replace('\r', '\n')
        lines = [line.strip() for line in text.split('\n')]
        
        i = 0
        while i < len(lines):
            line = lines[i]
            
            # تجاهل السطور الفارغة
            if not line:
                i += 1
                continue
            
            # تجاهل الأبواب والفصول
            if self.is_skip_line(line):
                i += 1
                continue
            
            # التحقق من وجود عنوان مع الرقم في نفس السطر (النمط 1)
            article_num, inline_title = self.extract_article_with_inline_title(line)
            
            if article_num:
                # النمط 1: رقم + عنوان في نفس السطر
                i += 1
                text_lines = []
                
                # جمع النص
                while i < len(lines):
                    current = lines[i]
                    
                    if not current:
                        i += 1
                        continue
                    
                    if self.is_skip_line(current):
                        i += 1
                        continue
                    
                    if self.is_article_start(current):
                        break
                    
                    text_lines.append(current)
                    i += 1
                
                article_text = ' '.join(text_lines).strip()
                
                if article_text and len(article_text) > 5:
                    articles.append({
                        'number': article_num,
                        'title': inline_title,
                        'text': article_text,
                        'pattern': 1
                    })
                    if self.verbose:
                        print(f"  ✓ المادة {article_num} [النمط 1]: عنوان مباشر")
                
                continue
            
            # التحقق من رقم المادة فقط (النمط 2 أو 3)
            article_num = self.extract_article_number(line)
            
            if article_num:
                i += 1
                
                # الآن نحتاج لتحديد: هل النمط 2 أم 3؟
                article_title = ''
                text_lines = []
                pattern_type = 3  # افتراضياً النمط 3
                
                # فحص السطر التالي
                if i < len(lines):
                    next_line = lines[i]
                    
                    # تجاوز السطور الفارغة
                    while i < len(lines) and not lines[i].strip():
                        i += 1
                    
                    if i < len(lines):
                        next_line = lines[i]
                        
                        # التحقق: هل هذا عنوان؟
                        if not self.is_article_start(next_line) and not self.is_skip_line(next_line):
                            # فحص السطر الذي بعده
                            peek_line = lines[i + 1] if i + 1 < len(lines) else None
                            
                            if self.is_likely_title(next_line, peek_line):
                                # النمط 2: هذا عنوان
                                article_title = next_line
                                pattern_type = 2
                                i += 1
                                
                                if self.verbose:
                                    print(f"  ✓ المادة {article_num} [النمط 2]: عنوان منفصل")
                            else:
                                # النمط 3: لا يوجد عنوان، هذا نص المادة
                                pattern_type = 3
                                if self.verbose:
                                    print(f"  ✓ المادة {article_num} [النمط 3]: بدون عنوان")
                
                # جمع نص المادة
                while i < len(lines):
                    current = lines[i]
                    
                    if not current:
                        i += 1
                        continue
                    
                    if self.is_skip_line(current):
                        i += 1
                        continue
                    
                    if self.is_article_start(current):
                        break
                    
                    text_lines.append(current)
                    i += 1
                
                article_text = ' '.join(text_lines).strip()
                
                if article_text and len(article_text) > 5:
                    articles.append({
                        'number': article_num,
                        'title': article_title,
                        'text': article_text,
                        'pattern': pattern_type
                    })
                
                continue
            
            # ليس مادة، انتقل للسطر التالي
            i += 1
        
        return articles
    
    def set_verbose(self, verbose: bool):
        """تفعيل/تعطيل الطباعة التفصيلية"""
        self.verbose = verbose


def scan_law_files(base_path: Path) -> List[Dict]:
    """مسح جميع ملفات القوانين من المجلد"""
    laws_data = []
    
    print(f"📂 جاري مسح ملفات القوانين من: {base_path}")
    
    if not base_path.exists():
        print(f"❌ خطأ: المجلد {base_path} غير موجود!")
        return laws_data
    
    # البحث في كل المجلدات الفرعية
    for category_dir in base_path.iterdir():
        if not category_dir.is_dir():
            continue
        
        category_name = category_dir.name
        
        # معالجة الأسماء المشفرة
        if '#U' in category_name:
            try:
                decoded = ''
                parts = category_name.split('#U')
                for part in parts:
                    if part and len(part) >= 4:
                        try:
                            code = int(part[:4], 16)
                            decoded += chr(code) + part[4:]
                        except:
                            decoded += part
                    else:
                        decoded += part
                category_name = decoded if decoded else category_name
            except:
                pass
        
        # البحث عن ملفات txt
        txt_files = list(category_dir.glob('*.txt'))
        
        for law_file in txt_files:
            law_name = law_file.stem
            
            try:
                with open(law_file, 'r', encoding='utf-8') as f:
                    full_text = f.read()
                
                # استخراج معلومات القانون
                law_type = 'قانون'
                law_year = ''
                
                if 'قرار' in law_name:
                    law_type = 'قرار'
                elif 'دستور' in law_name:
                    law_type = 'دستور'
                elif 'مرسوم' in law_name:
                    law_type = 'مرسوم'
                elif 'نظام' in law_name:
                    law_type = 'نظام'
                elif 'لائحة' in law_name:
                    law_type = 'لائحة'
                
                # استخراج السنة
                year_match = re.search(r'(\d{4})', law_name)
                if year_match:
                    law_year = year_match.group(1)
                
                laws_data.append({
                    'name': law_name,
                    'category': category_name,
                    'type': law_type,
                    'year': law_year,
                    'full_text': full_text
                })
                
            except Exception as e:
                print(f"  ⚠️  تحذير: خطأ في قراءة {law_name}: {e}")
    
    return laws_data


def rebuild_database_with_edit_support():
    """
    إعادة بناء قاعدة البيانات مع دعم التعديل
    """
    print("="*80)
    print("منظومة التبيان - الإصدار 4.0 المطور")
    print("إعادة بناء قاعدة البيانات مع دعم تعديل المواد")
    print("المبرمج: الأستاذ المحامي محمود صراب")
    print("="*80)
    print()
    
    # تحديد مسار ملفات القوانين
    possible_paths = [
        Path('./منظومة القوانين'),
        Path('../منظومة القوانين'),
        Path('./القوانين'),
    ]
    
    laws_path = None
    for path in possible_paths:
        if path.exists():
            laws_path = path
            break
    
    if laws_path is None:
        print("❌ خطأ: لم يتم العثور على مجلد القوانين!")
        return
    
    # مسح الملفات
    laws_data = scan_law_files(laws_path)
    print(f"✓ تم العثور على {len(laws_data)} قانون")
    print()
    
    if len(laws_data) == 0:
        print("❌ خطأ: لم يتم العثور على أي قوانين!")
        return
    
    # إنشاء المحلل الذكي
    parser = IntelligentLegalParser()
    parser.set_verbose(True)
    
    # الاتصال بقاعدة البيانات
    db_path = 'law.db'
    conn = sqlite3.connect(db_path)
    cursor = conn.cursor()
    
    print("🔧 جاري إعادة إنشاء الجداول مع دعم التعديل...")
    
    # حذف الجداول القديمة
    cursor.execute('DROP TABLE IF EXISTS articles_fts')
    cursor.execute('DROP TABLE IF EXISTS article_edits')
    cursor.execute('DROP TABLE IF EXISTS articles')
    cursor.execute('DROP TABLE IF EXISTS laws')
    
    # جدول القوانين
    cursor.execute('''
        CREATE TABLE laws (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            law_name TEXT NOT NULL,
            category TEXT NOT NULL,
            law_type TEXT,
            law_year TEXT,
            full_text TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ''')
    
    # جدول المواد مع دعم التعديل
    cursor.execute('''
        CREATE TABLE articles (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            law_id INTEGER NOT NULL,
            article_number TEXT NOT NULL,
            article_title TEXT,
            article_text TEXT NOT NULL,
            pattern_type INTEGER,
            is_edited BOOLEAN DEFAULT 0,
            edit_count INTEGER DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (law_id) REFERENCES laws(id)
        )
    ''')
    
    # جدول تاريخ التعديلات
    cursor.execute('''
        CREATE TABLE article_edits (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            article_id INTEGER NOT NULL,
            old_title TEXT,
            new_title TEXT,
            old_text TEXT NOT NULL,
            new_text TEXT NOT NULL,
            edit_reason TEXT,
            edited_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (article_id) REFERENCES articles(id)
        )
    ''')
    
    # جدول البحث النصي
    cursor.execute('''
        CREATE VIRTUAL TABLE articles_fts USING fts5(
            article_number,
            article_title,
            article_text,
            content=articles,
            tokenize='unicode61'
        )
    ''')
    
    # معالجة القوانين
    print()
    print("⚙️  جاري معالجة القوانين واستخراج المواد...")
    print()
    
    total_articles = 0
    pattern_stats = {1: 0, 2: 0, 3: 0}
    
    for idx, law_data in enumerate(laws_data, 1):
        print(f"[{idx}/{len(laws_data)}] {law_data['name']}")
        
        # إدخال القانون
        cursor.execute('''
            INSERT INTO laws (law_name, category, law_type, law_year, full_text)
            VALUES (?, ?, ?, ?, ?)
        ''', (law_data['name'], law_data['category'], law_data['type'], 
              law_data['year'], law_data['full_text']))
        
        law_id = cursor.lastrowid
        
        # استخراج المواد
        articles = parser.extract_articles(law_data['full_text'], law_data['name'])
        
        # إدخال المواد
        for article in articles:
            cursor.execute('''
                INSERT INTO articles (
                    law_id, article_number, article_title, article_text, 
                    pattern_type, is_edited, edit_count
                )
                VALUES (?, ?, ?, ?, ?, 0, 0)
            ''', (law_id, article['number'], article['title'], 
                  article['text'], article['pattern']))
            
            article_id = cursor.lastrowid
            
            # إدخال في جدول البحث
            cursor.execute('''
                INSERT INTO articles_fts (rowid, article_number, article_title, article_text)
                VALUES (?, ?, ?, ?)
            ''', (article_id, article['number'], article['title'], article['text']))
            
            total_articles += 1
            pattern_stats[article['pattern']] += 1
        
        print(f"  ✓ تم استخراج {len(articles)} مادة")
        print()
    
    # إنشاء الفهارس
    print("📊 جاري إنشاء الفهارس...")
    cursor.execute('CREATE INDEX idx_articles_law_id ON articles(law_id)')
    cursor.execute('CREATE INDEX idx_articles_number ON articles(article_number)')
    cursor.execute('CREATE INDEX idx_articles_edited ON articles(is_edited)')
    cursor.execute('CREATE INDEX idx_laws_category ON laws(category)')
    cursor.execute('CREATE INDEX idx_edits_article ON article_edits(article_id)')
    
    conn.commit()
    conn.close()
    
    print()
    print("="*80)
    print("✅ تم إعادة بناء قاعدة البيانات بنجاح!")
    print("="*80)
    print(f"📊 الإحصائيات:")
    print(f"   • عدد القوانين: {len(laws_data)}")
    print(f"   • عدد المواد المستخرجة: {total_articles}")
    print(f"   • النمط 1 (رقم + عنوان مباشر): {pattern_stats[1]} مادة")
    print(f"   • النمط 2 (رقم ← عنوان ← نص): {pattern_stats[2]} مادة")
    print(f"   • النمط 3 (رقم ← نص بدون عنوان): {pattern_stats[3]} مادة")
    print(f"   • قاعدة البيانات: {db_path}")
    print()
    print("✅ الميزات الجديدة:")
    print("   • دعم تعديل المواد مع حفظ التاريخ")
    print("   • تتبع عدد التعديلات لكل مادة")
    print("   • حفظ النسخ القديمة من المواد")
    print("="*80)


if __name__ == '__main__':
    rebuild_database_with_edit_support()
