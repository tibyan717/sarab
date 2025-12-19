/**
 * وحدة تعديل المواد القانونية
 * جزء من منظومة التبيان 4.0
 */

// فتح نافذة تعديل المادة
function openEditArticleModal(articleId, currentTitle, currentText) {
    const modal = document.createElement('div');
    modal.id = 'edit-article-modal';
    modal.className = 'modal-overlay';
    modal.innerHTML = `
        <div class="modal-container">
            <div class="modal-header">
                <h2><i class="fas fa-edit"></i> تعديل المادة</h2>
                <button class="modal-close" onclick="closeEditModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            
            <div class="modal-body">
                <form id="edit-article-form" onsubmit="submitArticleEdit(event, ${articleId})">
                    <div class="form-group">
                        <label><i class="fas fa-heading"></i> عنوان المادة</label>
                        <input type="text" id="edit-article-title" value="${escapeHtml(currentTitle || '')}" 
                               class="form-control" placeholder="عنوان المادة (اختياري)">
                        <small class="form-hint">يمكن ترك هذا الحقل فارغاً إذا لم يكن للمادة عنوان</small>
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-file-alt"></i> نص المادة *</label>
                        <textarea id="edit-article-text" rows="10" 
                                  class="form-control" required>${escapeHtml(currentText)}</textarea>
                        <small class="form-hint">نص المادة القانونية كاملاً</small>
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-comment"></i> سبب التعديل</label>
                        <input type="text" id="edit-reason" class="form-control" 
                               placeholder="اذكر سبب التعديل (اختياري)">
                        <small class="form-hint">مثال: تصحيح خطأ إملائي، تحديث المعلومات، إلخ</small>
                    </div>
                    
                    <div class="modal-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeEditModal()">
                            <i class="fas fa-times"></i> إلغاء
                        </button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> حفظ التعديلات
                        </button>
                    </div>
                </form>
            </div>
            
            <div class="modal-footer">
                <button class="btn btn-info" onclick="viewEditHistory(${articleId})">
                    <i class="fas fa-history"></i> عرض تاريخ التعديلات
                </button>
            </div>
        </div>
    `;
    
    document.body.appendChild(modal);
    
    // إضافة تأثير الظهور
    setTimeout(() => modal.classList.add('active'), 10);
}

// إغلاق نافذة التعديل
function closeEditModal() {
    const modal = document.getElementById('edit-article-modal');
    if (modal) {
        modal.classList.remove('active');
        setTimeout(() => modal.remove(), 300);
    }
}

// حفظ التعديلات
async function submitArticleEdit(event, articleId) {
    event.preventDefault();
    
    const title = document.getElementById('edit-article-title').value.trim();
    const text = document.getElementById('edit-article-text').value.trim();
    const reason = document.getElementById('edit-reason').value.trim();
    
    if (!text) {
        alert('الرجاء إدخال نص المادة');
        return;
    }
    
    // إظهار حالة التحميل
    const submitBtn = event.target.querySelector('button[type="submit"]');
    const originalText = submitBtn.innerHTML;
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الحفظ...';
    
    try {
        const formData = new FormData();
        formData.append('action', 'update_article');
        formData.append('article_id', articleId);
        formData.append('article_title', title);
        formData.append('article_text', text);
        formData.append('edit_reason', reason);
        formData.append('json', '1');
        
        const response = await fetch('index_v4.php', {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();
        
        if (result.success) {
            showNotification('تم حفظ التعديلات بنجاح', 'success');
            closeEditModal();
            
            // تحديث عرض المادة في الصفحة
            updateArticleDisplay(articleId, title, text);
            
            // تحديث الإحصائيات
            loadStats();
        } else {
            showNotification('خطأ: ' + result.message, 'error');
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalText;
        }
    } catch (error) {
        console.error('خطأ في حفظ التعديلات:', error);
        showNotification('حدث خطأ في حفظ التعديلات', 'error');
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalText;
    }
}

// عرض تاريخ التعديلات
async function viewEditHistory(articleId) {
    try {
        const response = await fetch(`index_v4.php?action=get_edit_history&article_id=${articleId}&json=1`);
        const history = await response.json();
        
        let historyHtml = '';
        
        if (history.length === 0) {
            historyHtml = '<p class="empty-message">لم يتم إجراء أي تعديلات على هذه المادة</p>';
        } else {
            historyHtml = '<div class="history-timeline">';
            history.forEach((edit, index) => {
                const editDate = new Date(edit.edited_at);
                historyHtml += `
                    <div class="history-item">
                        <div class="history-badge">${index + 1}</div>
                        <div class="history-content">
                            <div class="history-header">
                                <strong>التعديل رقم ${index + 1}</strong>
                                <span class="history-date">${editDate.toLocaleString('ar-EG')}</span>
                            </div>
                            ${edit.edit_reason ? `
                                <div class="history-reason">
                                    <i class="fas fa-comment"></i> <strong>السبب:</strong> ${escapeHtml(edit.edit_reason)}
                                </div>
                            ` : ''}
                            <div class="history-changes">
                                <div class="change-item">
                                    <div class="change-label"><i class="fas fa-minus-circle"></i> العنوان القديم:</div>
                                    <div class="change-value old-value">${escapeHtml(edit.old_title || 'لا يوجد')}</div>
                                </div>
                                <div class="change-item">
                                    <div class="change-label"><i class="fas fa-plus-circle"></i> العنوان الجديد:</div>
                                    <div class="change-value new-value">${escapeHtml(edit.new_title || 'لا يوجد')}</div>
                                </div>
                                <details class="text-comparison">
                                    <summary>عرض مقارنة النصوص</summary>
                                    <div class="comparison-content">
                                        <div class="old-text">
                                            <strong>النص القديم:</strong>
                                            <pre>${escapeHtml(edit.old_text)}</pre>
                                        </div>
                                        <div class="new-text">
                                            <strong>النص الجديد:</strong>
                                            <pre>${escapeHtml(edit.new_text)}</pre>
                                        </div>
                                    </div>
                                </details>
                            </div>
                        </div>
                    </div>
                `;
            });
            historyHtml += '</div>';
        }
        
        const modal = document.createElement('div');
        modal.id = 'history-modal';
        modal.className = 'modal-overlay';
        modal.innerHTML = `
            <div class="modal-container modal-large">
                <div class="modal-header">
                    <h2><i class="fas fa-history"></i> تاريخ التعديلات</h2>
                    <button class="modal-close" onclick="closeHistoryModal()">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <div class="modal-body">
                    ${historyHtml}
                </div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" onclick="closeHistoryModal()">
                        <i class="fas fa-times"></i> إغلاق
                    </button>
                </div>
            </div>
        `;
        
        document.body.appendChild(modal);
        setTimeout(() => modal.classList.add('active'), 10);
        
    } catch (error) {
        console.error('خطأ في تحميل التاريخ:', error);
        showNotification('حدث خطأ في تحميل تاريخ التعديلات', 'error');
    }
}

// إغلاق نافذة التاريخ
function closeHistoryModal() {
    const modal = document.getElementById('history-modal');
    if (modal) {
        modal.classList.remove('active');
        setTimeout(() => modal.remove(), 300);
    }
}

// تحديث عرض المادة بعد التعديل
function updateArticleDisplay(articleId, newTitle, newText) {
    // البحث عن المادة في الصفحة وتحديث عرضها
    const articleElements = document.querySelectorAll(`[data-article-id="${articleId}"]`);
    articleElements.forEach(element => {
        const titleElement = element.querySelector('.article-title');
        const textElement = element.querySelector('.article-text');
        
        if (titleElement && newTitle) {
            titleElement.textContent = newTitle;
        }
        if (textElement) {
            textElement.textContent = newText;
        }
        
        // إضافة علامة التعديل
        if (!element.querySelector('.edited-badge')) {
            const badge = document.createElement('span');
            badge.className = 'edited-badge';
            badge.innerHTML = '<i class="fas fa-edit"></i> معدّلة';
            element.querySelector('.result-header').appendChild(badge);
        }
    });
}

// إظهار إشعار
function showNotification(message, type = 'info') {
    const notification = document.createElement('div');
    notification.className = `notification notification-${type}`;
    notification.innerHTML = `
        <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}"></i>
        <span>${message}</span>
    `;
    
    document.body.appendChild(notification);
    
    setTimeout(() => notification.classList.add('show'), 10);
    
    setTimeout(() => {
        notification.classList.remove('show');
        setTimeout(() => notification.remove(), 300);
    }, 3000);
}

// تنظيف النصوص من HTML
function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}
