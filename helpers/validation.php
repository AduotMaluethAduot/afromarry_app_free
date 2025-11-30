<?php
/**
 * Enhanced Validation Helper
 * 
 * Provides comprehensive client and server-side validation
 */

require_once __DIR__ . '/../config/security.php';

class Validator {
    private $errors = [];
    private $data = [];
    
    public function __construct($data = []) {
        $this->data = $data;
    }
    
    /**
     * Validate required field
     */
    public function required($field, $label = null) {
        $label = $label ?? ucfirst(str_replace('_', ' ', $field));
        
        if (!isset($this->data[$field]) || trim($this->data[$field]) === '') {
            $this->errors[$field] = "$label is required";
            return false;
        }
        
        return true;
    }
    
    /**
     * Validate email
     */
    public function email($field, $label = null) {
        $label = $label ?? ucfirst(str_replace('_', ' ', $field));
        
        if (isset($this->data[$field]) && $this->data[$field] !== '') {
            if (!filter_var($this->data[$field], FILTER_VALIDATE_EMAIL)) {
                $this->errors[$field] = "$label must be a valid email address";
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Validate minimum length
     */
    public function minLength($field, $min, $label = null) {
        $label = $label ?? ucfirst(str_replace('_', ' ', $field));
        
        if (isset($this->data[$field])) {
            if (strlen(trim($this->data[$field])) < $min) {
                $this->errors[$field] = "$label must be at least $min characters";
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Validate maximum length
     */
    public function maxLength($field, $max, $label = null) {
        $label = $label ?? ucfirst(str_replace('_', ' ', $field));
        
        if (isset($this->data[$field])) {
            if (strlen(trim($this->data[$field])) > $max) {
                $this->errors[$field] = "$label must not exceed $max characters";
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Validate numeric
     */
    public function numeric($field, $label = null) {
        $label = $label ?? ucfirst(str_replace('_', ' ', $field));
        
        if (isset($this->data[$field]) && $this->data[$field] !== '') {
            if (!is_numeric($this->data[$field])) {
                $this->errors[$field] = "$label must be a number";
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Validate phone number
     */
    public function phone($field, $label = null) {
        $label = $label ?? ucfirst(str_replace('_', ' ', $field));
        
        if (isset($this->data[$field]) && $this->data[$field] !== '') {
            $phone = preg_replace('/[^0-9+-\s()]/', '', $this->data[$field]);
            if (strlen($phone) < 10) {
                $this->errors[$field] = "$label must be a valid phone number";
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Validate URL
     */
    public function url($field, $label = null) {
        $label = $label ?? ucfirst(str_replace('_', ' ', $field));
        
        if (isset($this->data[$field]) && $this->data[$field] !== '') {
            if (!filter_var($this->data[$field], FILTER_VALIDATE_URL)) {
                $this->errors[$field] = "$label must be a valid URL";
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Validate match (e.g., password confirmation)
     */
    public function matches($field, $match_field, $label = null) {
        $label = $label ?? ucfirst(str_replace('_', ' ', $field));
        
        if (isset($this->data[$field]) && isset($this->data[$match_field])) {
            if ($this->data[$field] !== $this->data[$match_field]) {
                $this->errors[$field] = "$label does not match";
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Validate enum (in array)
     */
    public function inArray($field, $allowed_values, $label = null) {
        $label = $label ?? ucfirst(str_replace('_', ' ', $field));
        
        if (isset($this->data[$field]) && $this->data[$field] !== '') {
            if (!in_array($this->data[$field], $allowed_values)) {
                $this->errors[$field] = "$label is invalid";
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Validate date
     */
    public function date($field, $format = 'Y-m-d', $label = null) {
        $label = $label ?? ucfirst(str_replace('_', ' ', $field));
        
        if (isset($this->data[$field]) && $this->data[$field] !== '') {
            $d = DateTime::createFromFormat($format, $this->data[$field]);
            if (!$d || $d->format($format) !== $this->data[$field]) {
                $this->errors[$field] = "$label must be a valid date";
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Validate file upload
     */
    public function file($field, $allowed_types = ['image/jpeg', 'image/png', 'image/gif'], $max_size = 5242880, $label = null) {
        $label = $label ?? ucfirst(str_replace('_', ' ', $field));
        
        if (!isset($_FILES[$field]) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
            if (isset($_FILES[$field]['error']) && $_FILES[$field]['error'] !== UPLOAD_ERR_NO_FILE) {
                $this->errors[$field] = "$label upload failed";
                return false;
            }
            return true; // File not required
        }
        
        $file = $_FILES[$field];
        
        // Check file size
        if ($file['size'] > $max_size) {
            $this->errors[$field] = "$label size exceeds maximum allowed size";
            return false;
        }
        
        // Check file type
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        
        if (!in_array($mime_type, $allowed_types)) {
            $this->errors[$field] = "$label type is not allowed";
            return false;
        }
        
        return true;
    }
    
    /**
     * Validate password strength
     */
    public function passwordStrength($field, $label = null) {
        $label = $label ?? ucfirst(str_replace('_', ' ', $field));
        
        if (isset($this->data[$field]) && $this->data[$field] !== '') {
            $password = $this->data[$field];
            $errors = validatePassword($password);
            
            if (!empty($errors)) {
                $this->errors[$field] = implode(', ', $errors);
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Get all errors
     */
    public function getErrors() {
        return $this->errors;
    }
    
    /**
     * Check if validation passed
     */
    public function isValid() {
        return empty($this->errors);
    }
    
    /**
     * Get validated data
     */
    public function getValidated() {
        return $this->data;
    }
    
    /**
     * Sanitize all data
     */
    public function sanitize() {
        foreach ($this->data as $key => $value) {
            if (is_string($value)) {
                $this->data[$key] = htmlspecialchars(trim($value), ENT_QUOTES, 'UTF-8');
            }
        }
        return $this;
    }
}

/**
 * Quick validation helper
 */
function validate($data, $rules) {
    $validator = new Validator($data);
    
    foreach ($rules as $field => $rule_string) {
        $rules_array = explode('|', $rule_string);
        
        foreach ($rules_array as $rule) {
            $rule_parts = explode(':', $rule);
            $rule_name = $rule_parts[0];
            $rule_value = $rule_parts[1] ?? null;
            
            switch ($rule_name) {
                case 'required':
                    $validator->required($field);
                    break;
                case 'email':
                    $validator->email($field);
                    break;
                case 'min':
                    $validator->minLength($field, (int)$rule_value);
                    break;
                case 'max':
                    $validator->maxLength($field, (int)$rule_value);
                    break;
                case 'numeric':
                    $validator->numeric($field);
                    break;
                case 'phone':
                    $validator->phone($field);
                    break;
                case 'url':
                    $validator->url($field);
                    break;
                case 'date':
                    $validator->date($field, $rule_value ?? 'Y-m-d');
                    break;
            }
        }
    }
    
    return $validator;
}

?>

