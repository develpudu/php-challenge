/**
 * Urbano Express Frontend Application
 * Main JavaScript logic for the frontend interface
 */

// API Configuration
const API_BASE_URL = '';
const API_ENDPOINTS = {
    login: '/auth/login',
    logout: '/auth/logout',
    orders: '/orders',
    health: '/health'
};

// Utility functions
const Utils = {
    /**
     * Make authenticated API request
     */
    async apiRequest(endpoint, options = {}) {
        const token = localStorage.getItem('auth_token');
        
        const defaultOptions = {
            headers: {
                'Content-Type': 'application/json',
                ...(token && { 'Authorization': `Bearer ${token}` })
            }
        };
        
        const mergedOptions = {
            ...defaultOptions,
            ...options,
            headers: {
                ...defaultOptions.headers,
                ...options.headers
            }
        };
        
        try {
            const response = await fetch(API_BASE_URL + endpoint, mergedOptions);
            const data = await response.json();
            
            // Handle token expiration
            if (response.status === 401 && token) {
                localStorage.removeItem('auth_token');
                localStorage.removeItem('current_user');
                window.location.reload();
                return null;
            }
            
            return {
                ok: response.ok,
                status: response.status,
                data: data
            };
        } catch (error) {
            console.error('API Request Error:', error);
            throw new Error('Error de conexión con el servidor');
        }
    },

    /**
     * Format date for display
     */
    formatDate(dateString) {
        const date = new Date(dateString);
        return date.toLocaleDateString('es-ES', {
            year: 'numeric',
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
    },

    /**
     * Format currency
     */
    formatCurrency(amount) {
        return new Intl.NumberFormat('es-AR', {
            style: 'currency',
            currency: 'ARS'
        }).format(amount);
    },

    /**
     * Validate email format
     */
    isValidEmail(email) {
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return emailRegex.test(email);
    },

    /**
     * Validate phone format (basic)
     */
    isValidPhone(phone) {
        const phoneRegex = /^[\+]?[0-9\s\-\(\)]{8,}$/;
        return phoneRegex.test(phone);
    },

    /**
     * Debounce function
     */
    debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }
};

// Order status configuration
const ORDER_STATUS = {
    pending: {
        label: 'Pendiente',
        class: 'badge-pending',
        icon: '⏳'
    },
    processing: {
        label: 'Procesando',
        class: 'badge-processing',
        icon: '🔄'
    },
    shipped: {
        label: 'Enviado',
        class: 'badge-shipped',
        icon: '🚚'
    },
    delivered: {
        label: 'Entregado',
        class: 'badge-delivered',
        icon: '✅'
    },
    cancelled: {
        label: 'Cancelado',
        class: 'badge-cancelled',
        icon: '❌'
    }
};

// Authentication service
const AuthService = {
    async login(username, password) {
        const response = await Utils.apiRequest(API_ENDPOINTS.login, {
            method: 'POST',
            body: JSON.stringify({ username, password })
        });
        
        if (response.ok && response.data.success) {
            localStorage.setItem('auth_token', response.data.data.token);
            localStorage.setItem('current_user', response.data.data.user_id);
            return response.data;
        } else {
            throw new Error(response.data.error?.message || 'Error al iniciar sesión');
        }
    },

    async logout() {
        try {
            await Utils.apiRequest(API_ENDPOINTS.logout, {
                method: 'POST'
            });
        } catch (error) {
            console.error('Logout error:', error);
        } finally {
            localStorage.removeItem('auth_token');
            localStorage.removeItem('current_user');
        }
    },

    isAuthenticated() {
        return !!localStorage.getItem('auth_token');
    },

    getCurrentUser() {
        return localStorage.getItem('current_user');
    },

    getToken() {
        return localStorage.getItem('auth_token');
    }
};

// Orders service
const OrdersService = {
    async getAll(filters = {}) {
        const queryParams = new URLSearchParams(filters).toString();
        const endpoint = queryParams ? `${API_ENDPOINTS.orders}?${queryParams}` : API_ENDPOINTS.orders;
        
        const response = await Utils.apiRequest(endpoint);
        
        if (response.ok && response.data.success) {
            return response.data.data || [];
        } else {
            throw new Error(response.data.error?.message || 'Error al cargar pedidos');
        }
    },

    async getById(id) {
        const response = await Utils.apiRequest(`${API_ENDPOINTS.orders}/${id}`);
        
        if (response.ok && response.data.success) {
            return response.data.data;
        } else {
            throw new Error(response.data.error?.message || 'Error al cargar pedido');
        }
    },

    async create(orderData) {
        const response = await Utils.apiRequest(API_ENDPOINTS.orders, {
            method: 'POST',
            body: JSON.stringify(orderData)
        });
        
        if (response.ok && response.data.success) {
            return response.data.data;
        } else {
            throw new Error(response.data.error?.message || 'Error al crear pedido');
        }
    },

    async updateStatus(id, status) {
        const response = await Utils.apiRequest(`${API_ENDPOINTS.orders}/${id}/status`, {
            method: 'PATCH',
            body: JSON.stringify({ status })
        });
        
        if (response.ok && response.data.success) {
            return response.data.data;
        } else {
            throw new Error(response.data.error?.message || 'Error al actualizar estado');
        }
    }
};

// Stats service
const StatsService = {
    async getDashboardStats() {
        try {
            const orders = await OrdersService.getAll();
            
            const stats = {
                totalOrders: orders.length,
                pendingOrders: orders.filter(o => o.status === 'pending').length,
                processingOrders: orders.filter(o => o.status === 'processing').length,
                shippedOrders: orders.filter(o => o.status === 'shipped').length,
                deliveredOrders: orders.filter(o => o.status === 'delivered').length,
                cancelledOrders: orders.filter(o => o.status === 'cancelled').length,
                totalRevenue: orders
                    .filter(o => o.status === 'delivered')
                    .reduce((sum, o) => sum + parseFloat(o.total_amount || 0), 0)
            };
            
            return stats;
        } catch (error) {
            console.error('Error loading stats:', error);
            return {
                totalOrders: 0,
                pendingOrders: 0,
                processingOrders: 0,
                shippedOrders: 0,
                deliveredOrders: 0,
                cancelledOrders: 0,
                totalRevenue: 0
            };
        }
    }
};

// Form validation
const FormValidator = {
    validateOrder(orderData) {
        const errors = {};
        
        if (!orderData.customer_name || orderData.customer_name.trim().length < 2) {
            errors.customer_name = 'El nombre del cliente es requerido (mínimo 2 caracteres)';
        }
        
        if (!orderData.customer_email || !Utils.isValidEmail(orderData.customer_email)) {
            errors.customer_email = 'El email del cliente es requerido y debe ser válido';
        }
        
        if (orderData.customer_phone && !Utils.isValidPhone(orderData.customer_phone)) {
            errors.customer_phone = 'El formato del teléfono no es válido';
        }
        
        if (!orderData.delivery_address || orderData.delivery_address.trim().length < 10) {
            errors.delivery_address = 'La dirección de entrega es requerida (mínimo 10 caracteres)';
        }
        
        if (!orderData.items || !Array.isArray(orderData.items) || orderData.items.length === 0) {
            errors.items = 'Debe agregar al menos un item al pedido';
        } else {
            orderData.items.forEach((item, index) => {
                if (!item.name || item.name.trim().length < 2) {
                    errors[`item_${index}_name`] = `El nombre del item ${index + 1} es requerido`;
                }
                if (!item.quantity || item.quantity < 1) {
                    errors[`item_${index}_quantity`] = `La cantidad del item ${index + 1} debe ser mayor a 0`;
                }
                if (!item.price || item.price <= 0) {
                    errors[`item_${index}_price`] = `El precio del item ${index + 1} debe ser mayor a 0`;
                }
            });
        }
        
        return {
            isValid: Object.keys(errors).length === 0,
            errors
        };
    }
};

// Export for global use
window.UrbanoExpress = {
    Utils,
    AuthService,
    OrdersService,
    StatsService,
    FormValidator,
    ORDER_STATUS,
    API_ENDPOINTS
};

// Initialize when DOM is loaded
document.addEventListener('DOMContentLoaded', function() {
    console.log('Urbano Express Frontend Loaded');
    
    // Check for authentication on page load
    if (AuthService.isAuthenticated()) {
        console.log('User authenticated:', AuthService.getCurrentUser());
    }
});