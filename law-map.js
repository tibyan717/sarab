/**
 * خارطة القوانين التفاعلية
 * مكتبة JavaScript لعرض خارطة تفاعلية قابلة للطي والتوسيع
 */

class InteractiveLawMap {
    constructor(containerId, data) {
        this.container = document.getElementById(containerId);
        this.data = data;
        this.render();
    }

    render() {
        const mapHTML = `
            <div class="law-map-container">
                <div class="law-map-header">
                    <h2><i class="fas fa-sitemap"></i> خارطة القوانين الليبية</h2>
                    <div class="map-controls">
                        <button class="btn-control" onclick="lawMap.expandAll()">
                            <i class="fas fa-plus-circle"></i> توسيع الكل
                        </button>
                        <button class="btn-control" onclick="lawMap.collapseAll()">
                            <i class="fas fa-minus-circle"></i> طي الكل
                        </button>
                    </div>
                </div>
                <div class="law-map-tree">
                    ${this.renderTree(this.data)}
                </div>
            </div>
        `;
        
        this.container.innerHTML = mapHTML;
        this.attachEvents();
    }

    renderTree(data) {
        let html = '<ul class="tree-root">';
        
        for (const [category, laws] of Object.entries(data)) {
            html += `
                <li class="tree-branch">
                    <div class="branch-header" onclick="lawMap.toggleBranch(this)">
                        <i class="fas fa-folder branch-icon"></i>
                        <i class="fas fa-folder-open branch-icon-open"></i>
                        <span class="branch-title">${category}</span>
                        <span class="branch-count">${laws.length} قانون</span>
                    </div>
                    <ul class="branch-children">
                        ${this.renderLaws(laws)}
                    </ul>
                </li>
            `;
        }
        
        html += '</ul>';
        return html;
    }

    renderLaws(laws) {
        let html = '';
        
        laws.forEach(law => {
            html += `
                <li class="tree-leaf">
                    <div class="leaf-header" onclick="lawMap.toggleLeaf(this)">
                        <i class="fas fa-file-alt leaf-icon"></i>
                        <i class="fas fa-file-pdf leaf-icon-open"></i>
                        <span class="leaf-title">${law.law_name}</span>
                        <span class="leaf-count">${law.article_count || 0} مادة</span>
                    </div>
                    <div class="leaf-details">
                        <div class="leaf-info">
                            <p><strong>نوع القانون:</strong> ${law.law_type || 'قانون'}</p>
                            <p><strong>عدد المواد:</strong> ${law.article_count || 0}</p>
                        </div>
                        <button class="btn-view" onclick="viewLaw(${law.id})">
                            <i class="fas fa-eye"></i> عرض القانون
                        </button>
                    </div>
                </li>
            `;
        });
        
        return html;
    }

    toggleBranch(element) {
        const branch = element.parentElement;
        branch.classList.toggle('expanded');
    }

    toggleLeaf(element) {
        const leaf = element.parentElement;
        leaf.classList.toggle('expanded');
    }

    expandAll() {
        const branches = this.container.querySelectorAll('.tree-branch, .tree-leaf');
        branches.forEach(branch => branch.classList.add('expanded'));
    }

    collapseAll() {
        const branches = this.container.querySelectorAll('.tree-branch, .tree-leaf');
        branches.forEach(branch => branch.classList.remove('expanded'));
    }

    attachEvents() {
        // يمكن إضافة أحداث إضافية هنا
    }
}

// دالة مساعدة لجلب بيانات القوانين
async function loadLawMapData() {
    try {
        const response = await fetch('?action=get_laws_hierarchy&json=1');
        const data = await response.json();
        return data;
    } catch (error) {
        console.error('خطأ في تحميل بيانات الخارطة:', error);
        return {};
    }
}

// متغير عام للوصول إلى الخارطة
let lawMap = null;

// تهيئة الخارطة عند تحميل الصفحة
document.addEventListener('DOMContentLoaded', async function() {
    const mapContainer = document.getElementById('law-map');
    if (mapContainer) {
        const data = await loadLawMapData();
        lawMap = new InteractiveLawMap('law-map', data);
    }
});
