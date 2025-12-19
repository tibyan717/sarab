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
            }
            break;
    }
    
    if (isset($_GET['json']) || isset($_POST['json'])) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($response, JSON_UNESCAPED_UNICODE);
        exit;
    }
    
} catch (Exception $e) {
    $error = $e->getMessage();
    if (isset($_GET['json']) || isset($_POST['json'])) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['error' => $error], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
?>