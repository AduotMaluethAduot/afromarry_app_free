/**
 * Enhanced Form Validation Library
 * Provides comprehensive client-side validation
 */

class FormValidator {
    constructor(formElement, options = {}) {
        this.form = formElement;
        this.errors = {};
        this.options = {
            showErrorsInline: true,
            errorClass: 'error',
            errorElementClass: 'field-error',
            ...options
        };
        
        this.init();
    }
    
    init() {
        // Add validation to all fields with data-validation attribute
        const fields = this.form.querySelectorAll('[data-validation]');
        fields.forEach(field => {
            field.addEventListener('blur', () => this.validateField(field));
            field.addEventListener('input', () => this.clearFieldError(field));
        });
        
        // Validate on form submit
        this.form.addEventListener('submit', (e) => {
            if (!this.validate()) {
                e.preventDefault();
                this.showFormErrors();
                return false;
            }
        });
    }
    
    validate() {
        this.errors = {};
        const fields = this.form.querySelectorAll('[data-validation]');
        
        fields.forEach(field => {
            this.validateField(field);
        });
        
        return Object.keys(this.errors).length === 0;
    }
    
    validateField(field) {
        const rules = field.getAttribute('data-validation').split('|');
        const value = field.value.trim();
        const fieldName = field.name || field.id;
        
        // Clear previous errors
        this.clearFieldError(field);
        
        for (const rule of rules) {
            const [ruleName, ruleValue] = rule.split(':');
            
            let isValid = true;
            let errorMessage = '';
            
            switch (ruleName) {
                case 'required':
                    if (!value) {
                        isValid = false;
                        errorMessage = this.getFieldLabel(field) + ' is required';
                    }
                    break;
                    
                case 'email':
                    if (value && !this.isValidEmail(value)) {
                        isValid = false;
                        errorMessage = 'Please enter a valid email address';
                    }
                    break;
                    
                case 'min':
                    const minLength = parseInt(ruleValue);
                    if (value && value.length < minLength) {
                        isValid = false;
                        errorMessage = this.getFieldLabel(field) + ` must be at least ${minLength} characters`;
                    }
                    break;
                    
                case 'max':
                    const maxLength = parseInt(ruleValue);
                    if (value && value.length > maxLength) {
                        isValid = false;
                        errorMessage = this.getFieldLabel(field) + ` must not exceed ${maxLength} characters`;
                    }
                    break;
                    
                case 'numeric':
                    if (value && isNaN(value)) {
                        isValid = false;
                        errorMessage = this.getFieldLabel(field) + ' must be a number';
                    }
                    break;
                    
                case 'phone':
                    if (value && !this.isValidPhone(value)) {
                        isValid = false;
                        errorMessage = 'Please enter a valid phone number';
                    }
                    break;
                    
                case 'url':
                    if (value && !this.isValidURL(value)) {
                        isValid = false;
                        errorMessage = 'Please enter a valid URL';
                    }
                    break;
                    
                case 'match':
                    const matchField = this.form.querySelector(`[name="${ruleValue}"]`);
                    if (value && matchField && value !== matchField.value) {
                        isValid = false;
                        errorMessage = 'Values do not match';
                    }
                    break;
                    
                case 'pattern':
                    const pattern = new RegExp(ruleValue);
                    if (value && !pattern.test(value)) {
                        isValid = false;
                        errorMessage = 'Invalid format';
                    }
                    break;
            }
            
            if (!isValid) {
                this.errors[fieldName] = errorMessage;
                if (this.options.showErrorsInline) {
                    this.showFieldError(field, errorMessage);
                }
                field.classList.add(this.options.errorClass);
                return false;
            }
        }
        
        return true;
    }
    
    showFieldError(field, message) {
        // Remove existing error
        this.clearFieldError(field);
        
        // Create error element
        const errorElement = document.createElement('div');
        errorElement.className = this.options.errorElementClass;
        errorElement.textContent = message;
        errorElement.style.color = '#EF4444';
        errorElement.style.fontSize = '0.875rem';
        errorElement.style.marginTop = '0.25rem';
        
        // Insert after field
        field.parentNode.appendChild(errorElement);
    }
    
    clearFieldError(field) {
        field.classList.remove(this.options.errorClass);
        
        const errorElement = field.parentNode.querySelector('.' + this.options.errorElementClass);
        if (errorElement) {
            errorElement.remove();
        }
        
        const fieldName = field.name || field.id;
        delete this.errors[fieldName];
    }
    
    showFormErrors() {
        if (Object.keys(this.errors).length > 0) {
            const firstError = Object.values(this.errors)[0];
            showMessage(firstError, 'error');
            
            // Scroll to first error
            const firstErrorField = this.form.querySelector('.' + this.options.errorClass);
            if (firstErrorField) {
                firstErrorField.scrollIntoView({ behavior: 'smooth', block: 'center' });
                firstErrorField.focus();
            }
        }
    }
    
    getFieldLabel(field) {
        const label = this.form.querySelector(`label[for="${field.id}"]`);
        if (label) {
            return label.textContent.replace('*', '').trim();
        }
        return field.placeholder || field.name || 'Field';
    }
    
    // Validation helper methods
    isValidEmail(email) {
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return emailRegex.test(email);
    }
    
    isValidPhone(phone) {
        const phoneRegex = /^[\+]?[1-9][\d]{0,15}$/;
        return phoneRegex.test(phone.replace(/\s/g, ''));
    }
    
    isValidURL(url) {
        try {
            new URL(url);
            return true;
        } catch {
            return false;
        }
    }
    
    getErrors() {
        return this.errors;
    }
    
    clearAllErrors() {
        this.errors = {};
        const errorFields = this.form.querySelectorAll('.' + this.options.errorClass);
        errorFields.forEach(field => this.clearFieldError(field));
    }
}

// Initialize validation on all forms with data-validate attribute
document.addEventListener('DOMContentLoaded', function() {
    const forms = document.querySelectorAll('form[data-validate]');
    forms.forEach(form => {
        new FormValidator(form);
    });
});

// Export for use in other scripts
window.FormValidator = FormValidator;

