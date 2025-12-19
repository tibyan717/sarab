<?php
/**
 * منظومة التبيان - نظام البحث في القوانين الليبية
 * المبرمج: الأستاذ المحامي محمود صراب
 * الإصدار: 4.0 المطور - مع دعم تعديل المواد
 */

// تعيين الترميز
header('Content-Type: text/html; charset=UTF-8');

// الاتصال بقاعدة البيانات
$db = new PDO('sqlite:law.db');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// معالجة الطلبات
$action = $_GET['action'] ?? $_POST['action'] ?? 'home';
$response = [];

try {
    switch ($action) {
        case 'search_by_number':
            $article_number = $_GET['article_number'] ?? '';
            $law_id = $_GET['law_id'] ?? '';
            
            if (!empty($article_number) && !empty($law_id)) {
                $stmt = $db->prepare("
                    SELECT a.*, l.law_name, l.category, l.law_type 
                    FROM articles a 
                    JOIN laws l ON a.law_id = l.id 
                    WHERE a.article_number = ? AND a.law_id = ?
                ");
                $stmt->execute([$article_number, $law_id]);
                $response = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
            break;
            
        case 'search_by_text':
            $search_text = $_GET['search_text'] ?? '';
            $law_id = $_GET['law_id'] ?? '';
            
            if (!empty($search_text)) {
                $query = "
                    SELECT DISTINCT a.*, l.law_name, l.category, l.law_type,
                    snippet(articles_fts, 2, '<mark>', '</mark>', '...', 64) as snippet
                    FROM articles_fts 
                    JOIN articles a ON articles_fts.rowid = a.id
                    JOIN laws l ON a.law_id = l.id 
                    WHERE articles_fts MATCH ?
                ";
                
                if (!empty($law_id)) {
                    $query .= " AND a.law_id = ?";
                    $stmt = $db->prepare($query);
                    $stmt->execute([$search_text, $law_id]);
                } else {
                    $stmt = $db->prepare($query);
                    $stmt->execute([$search_text]);
                }
                
                $response = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
            break;
            
        case 'get_categories':
            $stmt = $db->query("SELECT DISTINCT category FROM laws ORDER BY category");
            $response = $stmt->fetchAll(PDO::FETCH_ASSOC);
            break;
            
        case 'get_laws':
            $category = $_GET['category'] ?? '';
            if (!empty($category)) {
                $stmt = $db->prepare("SELECT * FROM laws WHERE category = ? ORDER BY law_name");
                $stmt->execute([$category]);
            } else {
                $stmt = $db->query("SELECT * FROM laws ORDER BY category, law_name");
            }
            $response = $stmt->fetchAll(PDO::FETCH_ASSOC);
            break;
            
        case 'get_law_details':
            $law_id = $_GET['law_id'] ?? '';
            if (!empty($law_id)) {
                $stmt = $db->prepare("SELECT * FROM laws WHERE id = ?");
                $stmt->execute([$law_id]);
                $law = $stmt->fetch(PDO::FETCH_ASSOC);
                
                $stmt = $db->prepare("SELECT * FROM articles WHERE law_id = ? ORDER BY CAST(article_number AS INTEGER)");
                $stmt->execute([$law_id]);
                $articles = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                $response = ['law' => $law, 'articles' => $articles];
            }
            break;
            
        case 'get_stats':
            $stmt = $db->query("SELECT COUNT(*) as law_count FROM laws");
            $law_count = $stmt->fetch(PDO::FETCH_ASSOC)['law_count'];
            
            $stmt = $db->query("SELECT COUNT(*) as article_count FROM articles");
            $article_count = $stmt->fetch(PDO::FETCH_ASSOC)['article_count'];
            
            $stmt = $db->query("SELECT COUNT(DISTINCT category) as category_count FROM laws");
            $category_count = $stmt->fetch(PDO::FETCH_ASSOC)['category_count'];
            
            $stmt = $db->query("SELECT COUNT(*) as edited_count FROM articles WHERE is_edited = 1");
            $edited_count = $stmt->fetch(PDO::FETCH_ASSOC)['edited_count'];
            
            $response = [
                'laws' => $law_count,
                'articles' => $article_count,
                'categories' => $category_count,
                'edited' => $edited_count
            ];
            break;
            
        case 'update_article':
            // تحديث المادة مع حفظ السجل القديم
            $article_id = $_POST['article_id'] ?? '';
            $new_title = $_POST['article_title'] ?? '';
            $new_text = $_POST['article_text'] ?? '';
            $edit_reason = $_POST['edit_reason'] ?? '';
            
            if (!empty($article_id) && !empty($new_text)) {
                // الحصول على البيانات القديمة
                $stmt = $db->prepare("SELECT * FROM articles WHERE id = ?");
                $stmt->execute([$article_id]);
                $old_article = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($old_article) {
                    // حفظ السجل القديم في جدول التعديلات
                    $stmt = $db->prepare("
                        INSERT INTO article_edits (article_id, old_title, new_title, old_text, new_text, edit_reason)
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $article_id,
                        $old_article['article_title'],
                        $new_title,
                        $old_article['article_text'],
                        $new_text,
                        $edit_reason
                    ]);
                    
                    // تحديث المادة
                    $stmt = $db->prepare("
                        UPDATE articles 
                        SET article_title = ?, 
                            article_text = ?, 
                            is_edited = 1, 
                            edit_count = edit_count + 1,
                            updated_at = CURRENT_TIMESTAMP
                        WHERE id = ?
                    ");
                    $stmt->execute([$new_title, $new_text, $article_id]);
                    
                    // تحديث جدول البحث النصي
                    $stmt = $db->prepare("
                        UPDATE articles_fts 
                        SET article_title = ?, article_text = ?
                        WHERE rowid = ?
                    ");
                    $stmt->execute([$new_title, $new_text, $article_id]);
                    
                    $response = ['success' => true, 'message' => 'تم تحديث المادة بنجاح'];
                } else {
                    $response = ['success' => false, 'message' => 'المادة غير موجودة'];
                }
            } else {
                $response = ['success' => false, 'message' => 'بيانات غير كاملة'];
            }
            break;
            
        case 'get_edit_history':
            // الحصول على تاريخ التعديلات للمادة
            $article_id = $_GET['article_id'] ?? '';
            
            if (!empty($article_id)) {
                $stmt = $db->prepare("
                    SELECT * FROM article_edits 
                    WHERE article_id = ? 
                    ORDER BY edited_at DESC
                ");
                $stmt->execute([$article_id]);
                $response = $stmt->fetchAll(PDO::FETCH_ASSOC);
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>منظومة التبيان - البحث في القوانين الليبية</title>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;600;700;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="edit-article.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        :root {
            --primary: #1e3a8a;
            --primary-light: #2563eb;
            --primary-dark: #1e40af;
            --secondary: #d4af37;
            --accent: #fbbf24;
            --bg: #f0f4f8;
            --surface: #ffffff;
            --text: #1e293b;
            --text-light: #64748b;
            --border: #cbd5e1;
            --shadow: rgba(30, 58, 138, 0.1);
            --shadow-lg: rgba(30, 58, 138, 0.15);
        }
        
        body {
            font-family: 'Cairo', sans-serif;
            background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
            color: var(--text);
            line-height: 1.8;
            min-height: 100vh;
        }
        
        .header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            padding: 2rem 0;
            box-shadow: 0 4px 20px var(--shadow-lg);
            position: relative;
            overflow: hidden;
        }
        
        .header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1440 320"><path fill="rgba(255,255,255,0.05)" d="M0,96L48,112C96,128,192,160,288,160C384,160,480,128,576,122.7C672,117,768,139,864,144C960,149,1056,139,1152,128C1248,117,1344,107,1392,101.3L1440,96L1440,320L1392,320C1344,320,1248,320,1152,320C1056,320,960,320,864,320C768,320,672,320,576,320C480,320,384,320,288,320C192,320,96,320,48,320L0,320Z"></path></svg>');
            background-size: cover;
            opacity: 0.3;
        }
        
        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 2rem;
            position: relative;
            z-index: 1;
        }
        
        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }
        
        .logo-section {
            display: flex;
            align-items: center;
            gap: 1.5rem;
        }
        
        .logo {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--secondary) 0%, #fbbf24 100%);
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            color: var(--primary);
            box-shadow: 0 8px 20px rgba(212, 175, 55, 0.4);
            transform: rotate(-5deg);
            transition: transform 0.3s ease;
        }
        
        .logo:hover {
            transform: rotate(0deg) scale(1.05);
        }
        
        .title-section h1 {
            font-size: 2.5rem;
            font-weight: 900;
            margin-bottom: 0.5rem;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.2);
        }
        
        .title-section p {
            font-size: 1.1rem;
            opacity: 0.95;
            font-weight: 300;
        }
        
        .developer-info {
            background: rgba(255,255,255,0.15);
            padding: 0.8rem 1.5rem;
            border-radius: 50px;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.2);
        }
        
        .developer-info i {
            color: var(--secondary);
            margin-left: 0.5rem;
        }
        
        .stats-bar {
            background: var(--surface);
            padding: 1.5rem;
            margin: -1rem 0 2rem;
            border-radius: 15px;
            box-shadow: 0 10px 30px var(--shadow);
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 2rem;
        }
        
        .stat-item {
            text-align: center;
            padding: 1rem;
            border-radius: 10px;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        
        .stat-item:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 15px var(--shadow);
        }
        
        .stat-item i {
            font-size: 2.5rem;
            color: var(--primary);
            margin-bottom: 0.5rem;
        }
        
        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--secondary);
            display: block;
        }
        
        .stat-label {
            color: var(--text-light);
            font-size: 0.95rem;
        }
        
        .search-panel {
            background: var(--surface);
            border-radius: 20px;
            padding: 2.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 40px var(--shadow);
        }
        
        .tabs {
            display: flex;
            gap: 1rem;
            margin-bottom: 2rem;
            border-bottom: 2px solid var(--border);
            flex-wrap: wrap;
        }
        
        .tab {
            padding: 1rem 2rem;
            background: transparent;
            border: none;
            color: var(--text-light);
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            border-radius: 10px 10px 0 0;
            transition: all 0.3s ease;
            position: relative;
            font-family: 'Cairo', sans-serif;
        }
        
        .tab:hover {
            background: var(--bg);
            color: var(--primary);
        }
        
        .tab.active {
            color: var(--primary);
            background: var(--bg);
        }
        
        .tab.active::after {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 0;
            right: 0;
            height: 3px;
            background: var(--secondary);
        }
        
        .tab i {
            margin-left: 0.5rem;
        }
        
        .tab-content {
            display: none;
        }
        
        .tab-content.active {
            display: block;
            animation: fadeIn 0.4s ease;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: var(--text);
            font-size: 1.05rem;
        }
        
        input[type="text"],
        input[type="number"],
        select,
        textarea {
            width: 100%;
            padding: 1rem 1.5rem;
            border: 2px solid var(--border);
            border-radius: 12px;
            font-size: 1rem;
            font-family: 'Cairo', sans-serif;
            transition: all 0.3s ease;
            background: var(--bg);
        }
        
        input:focus,
        select:focus,
        textarea:focus {
            outline: none;
            border-color: var(--primary);
            background: white;
            box-shadow: 0 0 0 4px rgba(30, 58, 138, 0.1);
        }
        
        .btn {
            padding: 1rem 2.5rem;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-family: 'Cairo', sans-serif;
            box-shadow: 0 4px 15px var(--shadow);
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 25px var(--shadow-lg);
        }
        
        .btn:active {
            transform: translateY(0);
        }
        
        .btn-secondary {
            background: linear-gradient(135deg, var(--secondary) 0%, var(--accent) 100%);
        }
        
        .results {
            margin-top: 2rem;
        }
        
        .result-item {
            background: var(--surface);
            padding: 2rem;
            margin-bottom: 1.5rem;
            border-radius: 15px;
            box-shadow: 0 5px 20px var(--shadow);
            border-right: 5px solid var(--secondary);
            transition: all 0.3s ease;
        }
        
        .result-item:hover {
            transform: translateX(-5px);
            box-shadow: 0 8px 30px var(--shadow-lg);
        }
        
        .result-header {
            display: flex;
            justify-content: space-between;
            align-items: start;
            margin-bottom: 1rem;
            flex-wrap: wrap;
            gap: 1rem;
        }
        
        .article-number {
            background: var(--primary);
            color: white;
            padding: 0.5rem 1.5rem;
            border-radius: 50px;
            font-weight: 700;
            font-size: 1.2rem;
        }
        
        .law-badge {
            background: var(--secondary);
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 600;
        }
        
        .article-title {
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--primary);
            margin: 1rem 0;
        }
        
        .article-text {
            line-height: 2;
            color: var(--text);
            background: var(--bg);
            padding: 1.5rem;
            border-radius: 10px;
            font-size: 1.05rem;
            white-space: pre-wrap;
        }
        
        .tree-view {
            background: var(--surface);
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 5px 20px var(--shadow);
        }
        
        .category-item {
            margin-bottom: 1rem;
        }
        
        .category-header {
            background: var(--primary);
            color: white;
            padding: 1rem 1.5rem;
            border-radius: 10px;
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: all 0.3s ease;
            font-weight: 600;
        }
        
        .category-header:hover {
            background: var(--primary-light);
            transform: translateX(-5px);
        }
        
        .category-content {
            display: none;
            padding: 1rem;
            margin-top: 0.5rem;
            background: var(--bg);
            border-radius: 10px;
        }
        
        .category-content.active {
            display: block;
            animation: slideDown 0.3s ease;
        }
        
        @keyframes slideDown {
            from { opacity: 0; max-height: 0; }
            to { opacity: 1; max-height: 1000px; }
        }
        
        .law-item {
            padding: 1rem;
            margin: 0.5rem 0;
            background: var(--surface);
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            border-right: 3px solid transparent;
        }
        
        .law-item:hover {
            border-right-color: var(--secondary);
            transform: translateX(-5px);
            box-shadow: 0 3px 10px var(--shadow);
        }
        
        .law-item-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .law-type-badge {
            background: var(--secondary);
            color: white;
            padding: 0.3rem 0.8rem;
            border-radius: 5px;
            font-size: 0.85rem;
            font-weight: 600;
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: var(--text-light);
        }
        
        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1rem;
            color: var(--border);
        }
        
        .loading {
            text-align: center;
            padding: 2rem;
            color: var(--primary);
        }
        
        .loading i {
            font-size: 3rem;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        
        mark {
            background: var(--accent);
            color: var(--primary-dark);
            padding: 0.2rem 0.4rem;
            border-radius: 3px;
            font-weight: 600;
        }
        
        /* زر العودة لأعلى الصفحة */
        .scroll-to-top {
            position: fixed;
            bottom: 30px;
            left: 30px;
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            border: none;
            border-radius: 50%;
            cursor: pointer;
            display: none;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            box-shadow: 0 4px 20px var(--shadow-lg);
            transition: all 0.3s ease;
            z-index: 1000;
        }
        
        .scroll-to-top:hover {
            transform: translateY(-5px);
            box-shadow: 0 6px 30px var(--shadow-lg);
        }
        
        .scroll-to-top.visible {
            display: flex;
        }
        
        .footer {
            text-align: center;
            padding: 2rem;
            margin-top: 3rem;
            color: var(--text-light);
            border-top: 2px solid var(--border);
        }
        
        .grid-2 {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
        }
        
        @media (max-width: 768px) {
            .header-content {
                text-align: center;
                justify-content: center;
            }
            
            .title-section h1 {
                font-size: 1.8rem;
            }
            
            .tabs {
                flex-direction: column;
            }
            
            .tab {
                width: 100%;
            }
            
            .result-header {
                flex-direction: column;
            }
            
            .scroll-to-top {
                bottom: 20px;
                left: 20px;
                width: 50px;
                height: 50px;
                font-size: 1.2rem;
            }
        }
    </style>
</head>
<body>
    <!-- زر العودة لأعلى الصفحة -->
    <button class="scroll-to-top" id="scrollToTopBtn" onclick="scrollToTop()">
        <i class="fas fa-arrow-up"></i>
    </button>

    <div class="header">
        <div class="container">
            <div class="header-content">
                <div class="logo-section">
                    <div class="logo">
                        <i class="fas fa-balance-scale"></i>
                    </div>
                    <div class="title-section">
                        <h1>منظومة التبيان</h1>
                        <p>نظام البحث الذكي في القوانين الليبية - الإصدار 4.0 المطور</p>
                    </div>
                </div>
                <div class="developer-info">
                    <i class="fas fa-gavel"></i>
                    <strong>المبرمج:</strong> الأستاذ المحامي محمود صراب
                </div>
            </div>
        </div>
    </div>
    
    <div class="container" style="margin-top: 2rem;">
        <div class="stats-bar" id="stats-bar">
            <div class="stat-item">
                <i class="fas fa-book"></i>
                <span class="stat-value" id="stat-laws">-</span>
                <div class="stat-label">قانون ومرسوم</div>
            </div>
            <div class="stat-item">
                <i class="fas fa-file-alt"></i>
                <span class="stat-value" id="stat-articles">-</span>
                <div class="stat-label">مادة قانونية</div>
            </div>
            <div class="stat-item">
                <i class="fas fa-folder"></i>
                <span class="stat-value" id="stat-categories">-</span>
                <div class="stat-label">تصنيف قانوني</div>
            </div>
        </div>
        
        <div class="search-panel">
            <div class="tabs">
                <button class="tab active" onclick="switchTab('number')">
                    <i class="fas fa-hashtag"></i>
                    البحث برقم المادة
                </button>
                <button class="tab" onclick="switchTab('text')">
                    <i class="fas fa-search"></i>
                    البحث بالنص
                </button>
                <button class="tab" onclick="switchTab('tree')">
                    <i class="fas fa-sitemap"></i>
                    خارطة القوانين
                </button>
            </div>
            
            <!-- البحث برقم المادة -->
            <div class="tab-content active" id="tab-number">
                <div class="grid-2">
                    <div class="form-group">
                        <label><i class="fas fa-hashtag"></i> رقم المادة</label>
                        <input type="number" id="article-number" placeholder="أدخل رقم المادة...">
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-book"></i> اختر القانون</label>
                        <select id="law-select-number">
                            <option value="">-- اختر القانون --</option>
                        </select>
                    </div>
                </div>
                <button class="btn" onclick="searchByNumber()">
                    <i class="fas fa-search"></i>
                    بحث
                </button>
            </div>
            
            <!-- البحث بالنص -->
            <div class="tab-content" id="tab-text">
                <div class="form-group">
                    <label><i class="fas fa-search"></i> نص البحث</label>
                    <input type="text" id="search-text" placeholder="أدخل الكلمة أو الجملة للبحث...">
                    <small style="color: var(--text-light); display: block; margin-top: 0.5rem;">
                        <i class="fas fa-info-circle"></i>
                        يمكنك البحث بكلمة أو جملة في جميع القوانين أو قانون محدد
                    </small>
                </div>
                <div class="form-group">
                    <label><i class="fas fa-filter"></i> تحديد القانون (اختياري)</label>
                    <select id="law-select-text">
                        <option value="">جميع القوانين</option>
                    </select>
                </div>
                <button class="btn" onclick="searchByText()">
                    <i class="fas fa-search"></i>
                    بحث متقدم
                </button>
            </div>
            
            <!-- خارطة القوانين -->
            <div class="tab-content" id="tab-tree">
                <div class="tree-view" id="tree-view">
                    <div class="loading">
                        <i class="fas fa-spinner"></i>
                        <p>جاري تحميل خارطة القوانين...</p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- منطقة عرض النتائج -->
        <div class="results" id="results"></div>
    </div>
    
    <div class="footer">
        <p>
            <strong>منظومة التبيان 3.0</strong> - نظام البحث الذكي في القوانين الليبية
            <br>
            برمجة وتطوير: <strong>الأستاذ المحامي محمود صراب</strong>
            <br>
            <small>جميع الحقوق محفوظة © <?php echo date('Y'); ?></small>
        </p>
    </div>
    
    <script>
        // وظيفة العودة لأعلى الصفحة
        function scrollToTop() {
            window.scrollTo({
                top: 0,
                behavior: 'smooth'
            });
        }
        
        // إظهار/إخفاء زر العودة لأعلى
        window.addEventListener('scroll', function() {
            const scrollBtn = document.getElementById('scrollToTopBtn');
            if (window.pageYOffset > 300) {
                scrollBtn.classList.add('visible');
            } else {
                scrollBtn.classList.remove('visible');
            }
        });
        
        // تحميل الإحصائيات
        async function loadStats() {
            try {
                const response = await fetch('?action=get_stats&json=1');
                const data = await response.json();
                document.getElementById('stat-laws').textContent = data.laws;
                document.getElementById('stat-articles').textContent = data.articles;
                document.getElementById('stat-categories').textContent = data.categories;
            } catch (error) {
                console.error('خطأ في تحميل الإحصائيات:', error);
            }
        }
        
        // تحميل قائمة القوانين
        async function loadLaws() {
            try {
                const response = await fetch('?action=get_laws&json=1');
                const laws = await response.json();
                
                const selectNumber = document.getElementById('law-select-number');
                const selectText = document.getElementById('law-select-text');
                
                laws.forEach(law => {
                    const option1 = document.createElement('option');
                    option1.value = law.id;
                    option1.textContent = law.law_name;
                    selectNumber.appendChild(option1);
                    
                    const option2 = document.createElement('option');
                    option2.value = law.id;
                    option2.textContent = law.law_name;
                    selectText.appendChild(option2);
                });
            } catch (error) {
                console.error('خطأ في تحميل القوانين:', error);
            }
        }
        
        // تحميل خارطة القوانين
        async function loadTreeView() {
            try {
                const categoriesResponse = await fetch('?action=get_categories&json=1');
                const categories = await categoriesResponse.json();
                
                let html = '';
                
                for (const category of categories) {
                    const lawsResponse = await fetch(`?action=get_laws&category=${encodeURIComponent(category.category)}&json=1`);
                    const laws = await lawsResponse.json();
                    
                    html += `
                        <div class="category-item">
                            <div class="category-header" onclick="toggleCategory(this)">
                                <span><i class="fas fa-folder"></i> ${category.category}</span>
                                <span><i class="fas fa-chevron-down"></i></span>
                            </div>
                            <div class="category-content">
                    `;
                    
                    laws.forEach(law => {
                        html += `
                            <div class="law-item" onclick="viewLawDetails(${law.id})">
                                <div class="law-item-header">
                                    <div>
                                        <strong>${law.law_name}</strong>
                                        ${law.law_year ? `<br><small style="color: var(--text-light);">السنة: ${law.law_year}</small>` : ''}
                                    </div>
                                    <span class="law-type-badge">${law.law_type}</span>
                                </div>
                            </div>
                        `;
                    });
                    
                    html += `
                            </div>
                        </div>
                    `;
                }
                
                document.getElementById('tree-view').innerHTML = html;
            } catch (error) {
                console.error('خطأ في تحميل الخارطة:', error);
                document.getElementById('tree-view').innerHTML = '<div class="empty-state"><p>حدث خطأ في تحميل البيانات</p></div>';
            }
        }
        
        // التبديل بين التبويبات
        function switchTab(tabName) {
            document.querySelectorAll('.tab').forEach(tab => tab.classList.remove('active'));
            document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
            
            event.target.closest('.tab').classList.add('active');
            document.getElementById('tab-' + tabName).classList.add('active');
            
            if (tabName === 'tree' && document.getElementById('tree-view').querySelector('.loading')) {
                loadTreeView();
            }
        }
        
        // فتح/إغلاق التصنيف
        function toggleCategory(element) {
            const content = element.nextElementSibling;
            const icon = element.querySelector('.fa-chevron-down, .fa-chevron-up');
            
            content.classList.toggle('active');
            icon.classList.toggle('fa-chevron-down');
            icon.classList.toggle('fa-chevron-up');
        }
        
        // البحث برقم المادة
        async function searchByNumber() {
            const articleNumber = document.getElementById('article-number').value;
            const lawId = document.getElementById('law-select-number').value;
            
            if (!articleNumber) {
                alert('الرجاء إدخال رقم المادة');
                return;
            }
            
            if (!lawId) {
                alert('الرجاء اختيار القانون');
                return;
            }
            
            showLoading();
            
            try {
                const response = await fetch(`?action=search_by_number&article_number=${articleNumber}&law_id=${lawId}&json=1`);
                const results = await response.json();
                displayResults(results);
            } catch (error) {
                console.error('خطأ في البحث:', error);
                showEmpty('حدث خطأ في البحث');
            }
        }
        
        // البحث بالنص
        async function searchByText() {
            const searchText = document.getElementById('search-text').value;
            const lawId = document.getElementById('law-select-text').value;
            
            if (!searchText) {
                alert('الرجاء إدخال نص البحث');
                return;
            }
            
            showLoading();
            
            try {
                let url = `?action=search_by_text&search_text=${encodeURIComponent(searchText)}`;
                if (lawId) {
                    url += `&law_id=${lawId}`;
                }
                url += '&json=1';
                
                const response = await fetch(url);
                const results = await response.json();
                displayResults(results);
            } catch (error) {
                console.error('خطأ في البحث:', error);
                showEmpty('حدث خطأ في البحث');
            }
        }
        
        // عرض تفاصيل القانون
        async function viewLawDetails(lawId) {
            showLoading();
            
            try {
                const response = await fetch(`?action=get_law_details&law_id=${lawId}&json=1`);
                const data = await response.json();
                
                let html = `
                    <div class="result-item">
                        <div class="result-header">
                            <h2>${data.law.law_name}</h2>
                            <span class="law-badge">${data.law.law_type}</span>
                        </div>
                        <div style="color: var(--text-light); margin-bottom: 1rem;">
                            <i class="fas fa-folder"></i> ${data.law.category}
                            ${data.law.law_year ? ` | <i class="fas fa-calendar"></i> ${data.law.law_year}` : ''}
                        </div>
                        <div style="background: var(--bg); padding: 1rem; border-radius: 10px; margin-bottom: 1rem;">
                            <strong>عدد المواد:</strong> ${data.articles.length} مادة
                        </div>
                `;
                
                if (data.articles.length > 0) {
                    html += '<h3 style="margin: 1.5rem 0;">المواد القانونية:</h3>';
                    data.articles.forEach(article => {
                        html += `
                            <div style="background: var(--surface); padding: 1rem; margin: 0.5rem 0; border-radius: 8px; border-right: 3px solid var(--secondary);" data-article-id="${article.id}">
                                <div style="display: flex; align-items: center; gap: 1rem; margin-bottom: 0.5rem; flex-wrap: wrap; justify-content: space-between;">
                                    <div style="display: flex; align-items: center; gap: 1rem; flex-wrap: wrap;">
                                        <span style="background: var(--primary); color: white; padding: 0.3rem 1rem; border-radius: 20px; font-weight: 600;">
                                            المادة ${article.article_number}
                                        </span>
                                        ${article.article_title ? `<strong style="color: var(--primary);" class="article-title">${article.article_title}</strong>` : ''}
                                        ${article.is_edited ? '<span class="edited-badge"><i class="fas fa-edit"></i> معدّلة</span>' : ''}
                                    </div>
                                    <button class="edit-article-btn" onclick="openEditArticleModal(${article.id}, '${escapeQuotes(article.article_title || '')}', '${escapeQuotes(article.article_text)}')">
                                        <i class="fas fa-edit"></i>
                                        تعديل
                                    </button>
                                </div>
                                <div class="article-text">
                                    ${article.article_text}
                                </div>
                            </div>
                        `;
                    });
                } else {
                    html += '<p style="color: var(--text-light); text-align: center; padding: 2rem;">لا توجد مواد محددة في هذا القانون</p>';
                }
                
                html += '</div>';
                
                document.getElementById('results').innerHTML = html;
                document.getElementById('results').scrollIntoView({ behavior: 'smooth' });
            } catch (error) {
                console.error('خطأ في عرض التفاصيل:', error);
                showEmpty('حدث خطأ في عرض التفاصيل');
            }
        }
        
        // عرض النتائج
        function displayResults(results) {
            const resultsDiv = document.getElementById('results');
            
            if (!results || results.length === 0) {
                showEmpty('لم يتم العثور على نتائج');
                return;
            }
            
            let html = `<h2 style="margin-bottom: 1.5rem; color: var(--primary);"><i class="fas fa-list"></i> نتائج البحث (${results.length})</h2>`;
            
            results.forEach(result => {
                html += `
                    <div class="result-item" data-article-id="${result.id}">
                        <div class="result-header">
                            <span class="article-number">المادة ${result.article_number}</span>
                            <div style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap;">
                                ${result.is_edited ? '<span class="edited-badge"><i class="fas fa-edit"></i> معدّلة</span>' : ''}
                                <span class="law-badge">${result.law_type}</span>
                            </div>
                        </div>
                        ${result.article_title ? `<div class="article-title">${result.article_title}</div>` : ''}
                        <div style="color: var(--text-light); margin-bottom: 1rem;">
                            <i class="fas fa-book"></i> ${result.law_name}
                            <br>
                            <i class="fas fa-folder"></i> ${result.category}
                        </div>
                        <div class="article-text">
                            ${result.snippet || result.article_text}
                        </div>
                        <div style="display: flex; gap: 1rem; margin-top: 1rem; flex-wrap: wrap;">
                            <button class="edit-article-btn" onclick="openEditArticleModal(${result.id}, '${escapeQuotes(result.article_title || '')}', '${escapeQuotes(result.article_text)}')">
                                <i class="fas fa-edit"></i>
                                تعديل المادة
                            </button>
                            <button class="btn btn-secondary" onclick="viewLawDetails(${result.law_id})">
                                <i class="fas fa-eye"></i>
                                عرض القانون كاملاً
                            </button>
                        </div>
                    </div>
                `;
            });
            
            resultsDiv.innerHTML = html;
            resultsDiv.scrollIntoView({ behavior: 'smooth' });
        }
        
        // عرض حالة التحميل
        function showLoading() {
            document.getElementById('results').innerHTML = `
                <div class="loading">
                    <i class="fas fa-spinner"></i>
                    <p>جاري البحث...</p>
                </div>
            `;
        }
        
        // عرض حالة فارغة
        function showEmpty(message) {
            document.getElementById('results').innerHTML = `
                <div class="empty-state">
                    <i class="fas fa-search"></i>
                    <h3>${message}</h3>
                    <p>حاول تغيير معايير البحث</p>
                </div>
            `;
        }
        
        // البحث عند الضغط على Enter
        document.getElementById('article-number').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') searchByNumber();
        });
        
        document.getElementById('search-text').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') searchByText();
        });
        
        // تنظيف علامات الاقتباس للجافاسكريبت
        function escapeQuotes(str) {
            if (!str) return '';
            return str.replace(/'/g, "\\'").replace(/"/g, '\\"').replace(/\n/g, '\\n').replace(/\r/g, '');
        }
        
        // تحميل البيانات عند فتح الصفحة
        window.addEventListener('DOMContentLoaded', function() {
            loadStats();
            loadLaws();
        });
    </script>
    <script src="edit-article.js"></script>
</body>
</html>
