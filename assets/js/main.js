/**
 * Main JavaScript utilities for SMS
 * Global functions used across the application
 */

const SMS = {
    /**
     * GET request
     */
    get(url, callback) {
        fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json'
            }
        })
        .then(response => response.json())
        .then(data => callback(data))
        .catch(error => {
            console.error('Error:', error);
            SMS.alert('An error occurred', 'error');
        });
    },

    /**
     * POST request with CSRF token
     */
    post(url, data, callback) {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const formData = new FormData();
        
        // Add CSRF token
        formData.append('csrf_token', csrfToken);
        
        // Add data
        if (data instanceof FormData) {
            for (let [key, value] of data) {
                if (key !== 'csrf_token') {
                    formData.append(key, value);
                }
            }
        } else if (typeof data === 'object') {
            for (let key in data) {
                formData.append(key, data[key]);
            }
        }

        fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            body: formData
        })
        .then(response => response.json())
        .then(data => callback(data))
        .catch(error => {
            console.error('Error:', error);
            SMS.alert('An error occurred', 'error');
        });
    },

    /**
     * Show alert message
     */
    alert(message, type) {
        type = type || 'info';
        
        const alertDiv = document.createElement('div');
        alertDiv.className = `alert alert-${type}`;
        alertDiv.style.cssText = `
            padding: 15px 20px;
            margin: 10px 0;
            border-radius: 5px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        `;
        alertDiv.innerHTML = `
            <span>${message}</span>
            <button style="background: none; border: none; color: inherit; cursor: pointer; font-size: 20px;" onclick="this.parentElement.remove();">&times;</button>
        `;

        const mainContent = document.getElementById('main-content') || document.body;
        mainContent.insertBefore(alertDiv, mainContent.firstChild);

        setTimeout(() => {
            alertDiv.remove();
        }, 5000);
    },

    /**
     * Show/hide loading spinner
     */
    loading(show) {
        let loader = document.getElementById('sms-loader');
        if (!loader) {
            loader = document.createElement('div');
            loader.id = 'sms-loader';
            loader.style.cssText = `
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                background: rgba(0, 0, 0, 0.5);
                display: none;
                justify-content: center;
                align-items: center;
                z-index: 9999;
            `;
            loader.innerHTML = '<div style="color: white; font-size: 24px;">Loading...</div>';
            document.body.appendChild(loader);
        }
        loader.style.display = show ? 'flex' : 'none';
    },

    /**
     * Confirm dialog
     */
    confirm(message, callback) {
        if (window.confirm(message)) {
            callback(true);
        } else {
            callback(false);
        }
    },

    /**
     * Format currency
     */
    formatMoney(amount) {
        return 'MWK ' + parseFloat(amount).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    },

    /**
     * Format date
     */
    formatDate(dateString) {
        const date = new Date(dateString);
        return date.toLocaleDateString('en-US', {year: 'numeric', month: 'short', day: 'numeric'});
    }
};

/**
 * On document ready
 */
document.addEventListener('DOMContentLoaded', function() {
    // Auto-dismiss alerts after 5 seconds
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        setTimeout(() => {
            alert.remove();
        }, 5000);
    });
});
