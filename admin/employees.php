<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Employee Management (admin/employees.php)
 * ============================================================================
 * 
 * Boggan wuxuu maamulaa shaqaalaha nidaamka (Employee CRUD).
 * Employee kasta wuxuu leeyahay saddex record:
 * 1. users table: username, email, password (authentication)
 * 2. employees table: full_name, phone, role, hire_date, salary
 * 3. driver_details table: (Driver keliya) license_number, vehicle_id
 * 
 * EMPLOYEE ROLES:
 * - Admin: Maamulaha guud (full access)
 * - Driver: Darawalka biyaha qaada (limited access)
 * - Cashier: Lacag qaataha (cash handling)
 * 
 * SHAQADA:
 * 1. UPDATE: Employee + User + driver_details update (transaction)
 * 2. DELETE: User tirtiritaan (CASCADE ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â‚¬Å¾Ã‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€šÃ‚Â ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¾Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¾ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â‚¬Å¾Ã‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â¦ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â‚¬Å¾Ã‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€šÃ‚Â ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¾Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â‚¬Å¾Ã‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€šÃ‚Â¦ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â‚¬Å¾Ã‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â¦ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â‚¬Å¾Ã‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€šÃ‚Â ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¾Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â‚¬Å¾Ã‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€šÃ‚Â¦ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â‚¬Å¾Ã‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€šÃ‚Â¦ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¾ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ employee auto-delete)
 * 3. CREATE: User + Employee + driver_details abuuritaan
 * 4. Search/Filter: Name, phone, role, status
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';

function validate_employee_role(string $role): bool {
    return in_array($role, ['Driver', 'Admin'], true);
}

function validate_person_name(string $name): bool {
    $name = trim($name);
    return $name !== '' && preg_match("/^[\p{L}]+(?:[ '\-][\p{L}]+)*$/u", $name) === 1;
}

function validate_phone_digits_only(?string $phone): bool {
    $phone = trim((string)$phone);
    return $phone === '' || preg_match('/^\d{6,20}$/', $phone) === 1;
}

function employee_code_exists(PDO $pdo, string $code, ?int $excludeEmployeeId = null): bool {
    if ($excludeEmployeeId) {
        $stmt = $pdo->prepare("SELECT 1 FROM employees WHERE employee_code = ? AND employee_id <> ? LIMIT 1");
        $stmt->execute([$code, $excludeEmployeeId]);
        return (bool)$stmt->fetchColumn();
    }
    $stmt = $pdo->prepare("SELECT 1 FROM employees WHERE employee_code = ? LIMIT 1");
    $stmt->execute([$code]);
    return (bool)$stmt->fetchColumn();
}

function next_employee_code(PDO $pdo): string {
    $stmt = $pdo->query("SELECT employee_code FROM employees WHERE employee_code LIKE 'EMP-%' ORDER BY employee_id DESC LIMIT 100");
    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $max = 0;
    foreach ($rows as $code) {
        if (preg_match('/^EMP-(\d{1,10})$/', (string)$code, $m)) {
            $n = (int)$m[1];
            if ($n > $max) {
                $max = $n;
            }
        }
    }
    return 'EMP-' . str_pad((string)($max + 1), 5, '0', STR_PAD_LEFT);
}

function employee_min_license_expiry(): string {
    return (new DateTime('+3 months'))->format('Y-m-d');
}

function employee_min_hire_date(): string {
    return date('Y-01-01');
}

if (isset($_GET['delete']) && ctype_digit($_GET['delete'])) {
    try {
        $empId = (int)$_GET['delete'];
        $stmt = $pdo->prepare("SELECT user_id FROM employees WHERE employee_id = ?");
        $stmt->execute([$empId]);
        $userId = $stmt->fetchColumn();
        if ($userId) {
            $pdo->beginTransaction();
            $emp = $pdo->prepare("UPDATE employees SET status='Inactive' WHERE employee_id = ?");
            $emp->execute([$empId]);
            $usr = $pdo->prepare("UPDATE users SET status='Inactive' WHERE user_id = ?");
            $usr->execute([(int)$userId]);
            $pdo->commit();
            admin_set_flash('success', 'Employee marked inactive.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        admin_set_flash('error', 'Deactivate failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/employees');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_employee'])) {
    try {
        $pdo->beginTransaction();

        if (!validate_employee_role($_POST['role_name'] ?? '')) {
            throw new RuntimeException('Only Driver or Admin can be created from employee module.');
        }

        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $username = trim((string)($_POST['username'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        if ($fullName === '' || $username === '') {
            throw new RuntimeException('Full Name and Username are required.');
        }
        if (!validate_person_name($fullName)) {
            throw new RuntimeException('Full Name waa xarfo kaliya. Number, dhibic, ama calaamado kale lama ogola.');
        }
        if (!validate_person_name($username)) {
            throw new RuntimeException('Username waa xarfo kaliya. Number, dhibic, ama calaamado kale lama ogola.');
        }
        if (!validate_phone_digits_only($phone)) {
            throw new RuntimeException('Phone number waa number kaliya. Qoraal, xaraf, ama dhibic lama ogola.');
        }
        $hireDate = date('Y-m-d');

        $roleStmt = $pdo->prepare("SELECT role_id FROM roles WHERE role_name = ?");
        $roleStmt->execute([$_POST['role_name']]);
        $roleId = (int)$roleStmt->fetchColumn();
        $isDriverRole = $_POST['role_name'] === 'Driver';
        $salaryType = $isDriverRole ? (string)($_POST['salary_type'] ?? 'Monthly') : 'Monthly';
        $basicSalary = ($isDriverRole && $salaryType === 'Monthly') ? (float)($_POST['basic_salary'] ?? 0) : 0;

        if ($isDriverRole) {
            if (empty($_POST['license_no'])) {
                throw new RuntimeException('Darawalka wuxuu u baahan yahay lambarka liisanka (License Number).');
            }
            if (empty($_POST['license_expiry'])) {
                throw new RuntimeException('Fadlan geli taariikhda uu dhacayo liisanka.');
            }
            $expiry = new DateTime($_POST['license_expiry']);
            $minExpiryDate = new DateTime(employee_min_license_expiry());
            if ($expiry < $minExpiryDate) {
                throw new RuntimeException('Liisanka waa inuu u harsan yahay ugu yaraan 3 bilood (Expire in ' . $minExpiryDate->format('Y-m-d') . ' or later).');
            }
        }

        $employeeStatus = $_POST['status'] ?? 'Active';
        $userStmt = $pdo->prepare("INSERT INTO users (username, email, phone, password_hash, role_id, status) VALUES (?, ?, ?, ?, ?, ?)");
        $userStmt->execute([
            $_POST['username'],
            $_POST['email'],
            $phone !== '' ? $phone : null,
            password_hash($_POST['password'], PASSWORD_DEFAULT),
            $roleId,
            $employeeStatus
        ]);
        $userId = (int)$pdo->lastInsertId();
        $employeeCode = next_employee_code($pdo);
        if (employee_code_exists($pdo, $employeeCode)) {
            // Prevent duplicate code crash by always moving to next available code.
            $employeeCode = next_employee_code($pdo);
            while (employee_code_exists($pdo, $employeeCode)) {
                $employeeCode = next_employee_code($pdo);
            }
        }

        $empStmt = $pdo->prepare("
            INSERT INTO employees (user_id, employee_code, full_name, hire_date, salary_type, basic_salary, notes, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $empStmt->execute([
            $userId,
            $employeeCode,
            $_POST['full_name'],
            $hireDate,
            $salaryType,
            $basicSalary,
            $_POST['notes'] ?: null,
            $employeeStatus
        ]);
        $employeeId = (int)$pdo->lastInsertId();

        if ($_POST['role_name'] === 'Driver') {
            $d = $pdo->prepare("INSERT INTO driver_details (employee_id, license_no, license_expiry, default_vehicle_id, driving_status) VALUES (?,?,?,?,?)");
            $d->execute([
                $employeeId,
                $_POST['license_no'],
                $_POST['license_expiry'] ?: null,
                null,
                'Available'
            ]);
        }

        $pdo->commit();
        admin_set_flash('success', 'Employee created with code: ' . $employeeCode);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $message = $e->getMessage();
        if (stripos($message, 'uq_users_email') !== false) {
            $message = 'Email already exists. Please use a different email.';
        } elseif (stripos($message, 'uq_users_username') !== false) {
            $message = 'Username already exists. Please choose another username.';
        } elseif (stripos($message, 'uq_employees_employee_code') !== false) {
            $message = 'Employee code already exists. Try again and a new code will be generated.';
        }
        admin_set_flash('error', 'Employee not saved: ' . $message);
    }
    header('Location: /biyo-system/admin/employees');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_employee']) && ctype_digit($_POST['employee_id'] ?? '')) {
    try {
        $pdo->beginTransaction();
        if (!validate_employee_role($_POST['role_name'] ?? '')) {
            throw new RuntimeException('Only Driver or Admin is allowed in employee module.');
        }

        $employeeId = (int)$_POST['employee_id'];
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $username = trim((string)($_POST['username'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        if ($fullName === '' || $username === '') {
            throw new RuntimeException('Full Name and Username are required.');
        }
        if (!validate_person_name($fullName)) {
            throw new RuntimeException('Full Name waa xarfo kaliya. Number, dhibic, ama calaamado kale lama ogola.');
        }
        if (!validate_person_name($username)) {
            throw new RuntimeException('Username waa xarfo kaliya. Number, dhibic, ama calaamado kale lama ogola.');
        }
        if (!validate_phone_digits_only($phone)) {
            throw new RuntimeException('Phone number waa number kaliya. Qoraal, xaraf, ama dhibic lama ogola.');
        }
        $requestedCode = trim((string)($_POST['employee_code'] ?? ''));
        if ($requestedCode === '') {
            $requestedCode = next_employee_code($pdo);
        }
        if (employee_code_exists($pdo, $requestedCode, $employeeId)) {
            throw new RuntimeException('Employee code already exists. Please use a different code.');
        }
        $roleStmt = $pdo->prepare("SELECT role_id FROM roles WHERE role_name = ?");
        $roleStmt->execute([$_POST['role_name']]);
        $roleId = (int)$roleStmt->fetchColumn();
        $isDriverRole = $_POST['role_name'] === 'Driver';
        $salaryType = $isDriverRole ? (string)($_POST['salary_type'] ?? 'Monthly') : 'Monthly';
        $basicSalary = ($isDriverRole && $salaryType === 'Monthly') ? (float)($_POST['basic_salary'] ?? 0) : 0;

        if ($isDriverRole) {
            if (empty($_POST['license_no'])) {
                throw new RuntimeException('Darawalka wuxuu u baahan yahay lambarka liisanka (License Number).');
            }
            if (empty($_POST['license_expiry'])) {
                throw new RuntimeException('Fadlan geli taariikhda uu dhacayo liisanka.');
            }
            $expiry = new DateTime($_POST['license_expiry']);
            $minExpiryDate = new DateTime(employee_min_license_expiry());
            if ($expiry < $minExpiryDate) {
                throw new RuntimeException('Liisanka waa inuu u harsan yahay ugu yaraan 3 bilood (Expire in ' . $minExpiryDate->format('Y-m-d') . ' or later).');
            }
        }

        $userIdStmt = $pdo->prepare("SELECT user_id FROM employees WHERE employee_id = ?");
        $userIdStmt->execute([$employeeId]);
        $userId = (int)$userIdStmt->fetchColumn();

        $employeeStatus = $_POST['status'] ?? 'Active';
        $userSql = "UPDATE users SET username = ?, email = ?, phone = ?, role_id = ?, status = ? WHERE user_id = ?";
        $userParams = [$_POST['username'], $_POST['email'], $phone !== '' ? $phone : null, $roleId, $employeeStatus, $userId];
        if (!empty($_POST['password'])) {
            $userSql = "UPDATE users SET username = ?, email = ?, phone = ?, role_id = ?, status = ?, password_hash = ? WHERE user_id = ?";
            $userParams = [$_POST['username'], $_POST['email'], $phone !== '' ? $phone : null, $roleId, $employeeStatus, password_hash($_POST['password'], PASSWORD_DEFAULT), $userId];
        }
        $uStmt = $pdo->prepare($userSql);
        $uStmt->execute($userParams);

        $eStmt = $pdo->prepare("UPDATE employees SET employee_code=?, full_name=?, salary_type=?, basic_salary=?, notes=?, status=? WHERE employee_id=?");
        $eStmt->execute([
            $requestedCode,
            $_POST['full_name'],
            $salaryType,
            $basicSalary,
            $_POST['notes'] ?: null,
            $employeeStatus,
            $employeeId
        ]);

        if ($_POST['role_name'] === 'Driver') {
            $exists = $pdo->prepare("SELECT driver_detail_id FROM driver_details WHERE employee_id = ? LIMIT 1");
            $exists->execute([$employeeId]);
            $driverDetailId = $exists->fetchColumn();
            if ($driverDetailId) {
                $d = $pdo->prepare("UPDATE driver_details SET license_no=?, license_expiry=?, default_vehicle_id=?, driving_status=? WHERE employee_id=?");
                $d->execute([
                    $_POST['license_no'],
                    $_POST['license_expiry'] ?: null,
                    null,
                    'Available',
                    $employeeId
                ]);
            } else {
                $d = $pdo->prepare("INSERT INTO driver_details (employee_id, license_no, license_expiry, default_vehicle_id, driving_status) VALUES (?,?,?,?,?)");
                $d->execute([
                    $employeeId,
                    $_POST['license_no'],
                    $_POST['license_expiry'] ?: null,
                    null,
                    'Available'
                ]);
            }
        } else {
            $del = $pdo->prepare("DELETE FROM driver_details WHERE employee_id = ?");
            $del->execute([$employeeId]);
        }

        $pdo->commit();
        admin_set_flash('success', 'Employee updated.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        admin_set_flash('error', 'Update failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/employees');
    exit();
}

// Removed quick_rate logic as requested by user

$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));
$where = [];
$params = [];
if ($search !== '') {
    $where[] = "(e.full_name LIKE ? OR u.email LIKE ? OR e.employee_code LIKE ?)";
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if ($statusFilter !== '') {
    $where[] = "e.status = ?";
    $params[] = $statusFilter;
}
$sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM employees e JOIN users u ON u.user_id=e.user_id $sqlWhere");
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 20);
$listStmt = $pdo->prepare("
    SELECT e.employee_id, e.employee_code, e.full_name, e.hire_date, u.email, r.role_name, e.status
    FROM employees e
    JOIN users u ON u.user_id = e.user_id
    JOIN roles r ON r.role_id = u.role_id
    LEFT JOIN driver_details d ON d.employee_id = e.employee_id
    $sqlWhere
    ORDER BY e.employee_id DESC
    LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}
");
$listStmt->execute($params);
$employees = $listStmt->fetchAll();

$employeeCount = (int)$pdo->query("SELECT COUNT(*) FROM employees")->fetchColumn();
$activeEmployeeCount = (int)$pdo->query("SELECT COUNT(*) FROM employees WHERE status='Active'")->fetchColumn();
$driverCount = (int)$pdo->query("SELECT COUNT(*) FROM users u JOIN roles r ON r.role_id=u.role_id WHERE r.role_name='Driver'")->fetchColumn();
$adminCount = (int)$pdo->query("SELECT COUNT(*) FROM users u JOIN roles r ON r.role_id=u.role_id WHERE r.role_name='Admin'")->fetchColumn();

$viewEmployee = null;
if (isset($_GET['view']) && ctype_digit($_GET['view'])) {
    $vStmt = $pdo->prepare("
        SELECT e.employee_id, e.employee_code, e.full_name, e.hire_date, e.salary_type, e.basic_salary, e.status, e.notes,
               u.username, u.email, u.phone, r.role_name, d.license_no, d.license_expiry, d.default_vehicle_id, d.driving_status,
               (SELECT AVG(rating) FROM driver_ratings dr WHERE dr.driver_id = e.employee_id) as rating
        FROM employees e
        JOIN users u ON u.user_id = e.user_id
        JOIN roles r ON r.role_id = u.role_id
        LEFT JOIN driver_details d ON d.employee_id = e.employee_id
        WHERE e.employee_id = ?
    ");
    $vStmt->execute([(int)$_GET['view']]);
    $viewEmployee = $vStmt->fetch();
}

$editEmployee = null;
if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $eStmt = $pdo->prepare("
        SELECT e.employee_id, e.employee_code, e.full_name, e.hire_date, e.salary_type, e.basic_salary, e.notes, e.status,
               u.username, u.email, u.phone, r.role_name, d.license_no, d.license_expiry, d.default_vehicle_id, d.driving_status, d.rating
        FROM employees e
        JOIN users u ON u.user_id = e.user_id
        JOIN roles r ON r.role_id = u.role_id
        LEFT JOIN driver_details d ON d.employee_id = e.employee_id
        WHERE e.employee_id = ?
    ");
    $eStmt->execute([(int)$_GET['edit']]);
    $editEmployee = $eStmt->fetch();
}

$minHireDate = employee_min_hire_date();
$maxHireDate = date('Y-m-d');
$userIdentityRows = $pdo->query("SELECT username, email FROM users ORDER BY user_id")->fetchAll();
$existingUsernames = [];
$existingEmails = [];
foreach ($userIdentityRows as $identityRow) {
    $existingUsernames[] = strtolower((string)$identityRow['username']);
    if (!empty($identityRow['email'])) {
        $existingEmails[] = strtolower((string)$identityRow['email']);
    }
}

ob_start();
$minLicenseExpiry = employee_min_license_expiry();
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-users', 'value' => $employeeCount, 'label' => 'Total Employees', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-badge-check', 'value' => $activeEmployeeCount, 'label' => 'Active Employees', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-truck-moving', 'value' => $driverCount, 'label' => 'Drivers', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-user-gear', 'value' => $adminCount, 'label' => 'Admins', 'color' => 'c4'],
]);
?>
<div class="page-actions">
    <button class="toggle-form-btn" type="button" data-open-modal="employeeModal">New Employee</button>
</div>
<section class="card">
    <form class="ui-form" method="GET">
        <?php echo ui_input('search', 'Search', 'text', $search, 'name/email/code', false); ?>
        <?php echo ui_select('status', 'Status', ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive'], $statusFilter, false); ?>
        <div class="ui-full"><?php echo ui_button('Apply Filters', 'apply_filters'); ?></div>
    </form>
</section>

<div id="employeeModal" class="modal-backdrop">
    <div class="modal-card">
        <div class="modal-head">
            <h3>New Employee</h3>
            <button class="modal-close-btn" type="button" data-close-modal>x</button>
        </div>
        <form class="ui-form employee-form" method="POST" autocomplete="off" data-min-license-expiry="<?php echo htmlspecialchars($minLicenseExpiry); ?>" data-existing-usernames="<?php echo htmlspecialchars(json_encode($existingUsernames), ENT_QUOTES, 'UTF-8'); ?>" data-existing-emails="<?php echo htmlspecialchars(json_encode($existingEmails), ENT_QUOTES, 'UTF-8'); ?>">
            <?php echo ui_input('full_name', 'Full Name', 'text', '', 'e.g. Maxamed Cali', true, 'text-only-input', ['autocomplete' => 'off', 'pattern' => "[A-Za-zÃƒâ‚¬-Ãƒâ€“ÃƒËœ-ÃƒÂ¶ÃƒÂ¸-ÃƒÂ¿' -]+", 'title' => 'Full Name waa xarfo kaliya. Number ama dhibic lama ogola.']); ?>
            <?php echo ui_select('role_name', 'Role', ['Admin' => 'Admin', 'Driver' => 'Driver']); ?>
            <?php echo ui_input('username', 'Username', 'text', '', 'e.g. Maxamed', true, 'username-only-input', ['autocomplete' => 'new-username', 'pattern' => "[\p{L}' -]+", 'title' => 'Username waa xarfo kaliya. Number ama symbol lama ogola.']); ?>
            <?php echo ui_input('email', 'Email', 'email', '', 'e.g. maxamed@example.com', true, '', ['autocomplete' => 'off']); ?>
            <?php echo ui_input('phone', 'Phone', 'text', '', '061xxxxxxx', false, '', ['autocomplete' => 'off', 'inputmode' => 'numeric', 'pattern' => '\d{6,20}', 'title' => 'Phone number waa number kaliya.']); ?>
            <?php echo ui_input('password', 'Password', 'password', '', 'Enter password', true, '', ['autocomplete' => 'new-password']); ?>

            <div class="driver-payroll-fields">
                <?php echo ui_select('salary_type', 'Salary Type', ['Monthly' => 'Monthly', 'Per Delivery' => 'Per Delivery']); ?>
            </div>
            <div class="driver-payroll-fields salary-monthly-wrap">
                <?php echo ui_input('basic_salary', 'Basic Salary', 'number', '0', '0', true, 'salary-monthly-field', ['min' => '0', 'step' => '0.01', 'autocomplete' => 'off']); ?>
            </div>
            <div class="ui-field role-driver-fields" style="display:none;">
                <label for="license_no">License Number</label>
                <input type="text" id="license_no" name="license_no" value="" placeholder="required for driver" class="ui-input" autocomplete="off">
            </div>
            <div class="ui-field role-driver-fields" style="display:none;">
                <label for="license_expiry">License Expiry</label>
                <input type="date" id="license_expiry" name="license_expiry" value="" class="ui-input" autocomplete="off">
            </div>
            <?php echo ui_select('status', 'Status', ['Active' => 'Active', 'Inactive' => 'Inactive'], 'Active'); ?>
            <?php echo ui_input('notes', 'Notes', 'text', '', 'optional', false, '', ['autocomplete' => 'off']); ?>
            <div class="ui-full"><?php echo ui_button('Save Employee', 'create_employee'); ?></div>
        </form>
    </div>
</div>

<div id="employeeValidationDialog" class="validation-dialog-backdrop" aria-hidden="true">
    <div class="validation-dialog-card" role="dialog" aria-modal="true" aria-labelledby="employeeValidationTitle">
        <div class="validation-dialog-icon"><i class="fi fi-rr-triangle-warning"></i></div>
        <div class="validation-dialog-body">
            <h3 id="employeeValidationTitle">License Expiry Warning</h3>
            <p id="employeeValidationMessage">License expiry waa inuu ka harsan yahay ugu yaraan 3 bilood.</p>
        </div>
        <div class="validation-dialog-actions">
            <button type="button" class="ui-btn" id="employeeValidationOk">OK</button>
        </div>
    </div>
</div>

<?php if ($viewEmployee): ?>
<section class="card">
    <h3>Employee Details</h3>
    <table>
        <tbody>
            <tr><th>Code</th><td><?php echo htmlspecialchars($viewEmployee['employee_code']); ?></td><th>Name</th><td><?php echo htmlspecialchars($viewEmployee['full_name']); ?></td></tr>
            <tr><th>Username</th><td><?php echo htmlspecialchars($viewEmployee['username']); ?></td><th>Email</th><td><?php echo htmlspecialchars($viewEmployee['email']); ?></td></tr>
            <tr><th>Phone</th><td><?php echo htmlspecialchars($viewEmployee['phone'] ?? '-'); ?></td><th>Role</th><td><?php echo htmlspecialchars($viewEmployee['role_name']); ?></td></tr>
            <tr><th>Hire Date</th><td><?php echo htmlspecialchars($viewEmployee['hire_date']); ?></td><th>Salary</th><td><?php echo htmlspecialchars($viewEmployee['salary_type'] === 'Monthly' ? ($viewEmployee['salary_type'] . ' / ' . $viewEmployee['basic_salary']) : $viewEmployee['salary_type']); ?></td></tr>
            <?php if ($viewEmployee['role_name'] === 'Driver'): ?>
                <tr><th>License No</th><td><?php echo htmlspecialchars($viewEmployee['license_no'] ?? '-'); ?></td><th>License Expiry</th><td><?php echo htmlspecialchars($viewEmployee['license_expiry'] ?? '-'); ?></td></tr>
                <tr><th>Rating</th><td colspan="3"><span class="badge badge-warning"><?php echo number_format((float)$viewEmployee['rating'], 1); ?> Stars</span> (Average from customer ratings)</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</section>
<?php endif; ?>

<?php if ($editEmployee): ?>
<section class="card">
    <h3>Edit Employee</h3>
    <form class="ui-form employee-form" method="POST" autocomplete="off" data-min-license-expiry="<?php echo htmlspecialchars($minLicenseExpiry); ?>" data-existing-usernames="<?php echo htmlspecialchars(json_encode($existingUsernames), ENT_QUOTES, 'UTF-8'); ?>" data-existing-emails="<?php echo htmlspecialchars(json_encode($existingEmails), ENT_QUOTES, 'UTF-8'); ?>" data-current-username="<?php echo htmlspecialchars(strtolower((string)$editEmployee['username'])); ?>" data-current-email="<?php echo htmlspecialchars(strtolower((string)$editEmployee['email'])); ?>">
        <input type="hidden" name="employee_id" value="<?php echo (int)$editEmployee['employee_id']; ?>">
        <?php echo ui_input('full_name', 'Full Name', 'text', $editEmployee['full_name'], 'e.g. Maxamed Cali', true, 'text-only-input', ['autocomplete' => 'off', 'pattern' => "[A-Za-zÃƒâ‚¬-Ãƒâ€“ÃƒËœ-ÃƒÂ¶ÃƒÂ¸-ÃƒÂ¿' -]+", 'title' => 'Full Name waa xarfo kaliya. Number ama dhibic lama ogola.']); ?>
        <input type="hidden" name="employee_code" value="<?php echo htmlspecialchars($editEmployee['employee_code']); ?>">
        <?php echo ui_select('role_name', 'Role', ['Admin' => 'Admin', 'Driver' => 'Driver'], $editEmployee['role_name']); ?>
        <?php echo ui_input('username', 'Username', 'text', $editEmployee['username'], 'e.g. Maxamed', true, 'username-only-input', ['autocomplete' => 'new-username', 'pattern' => "[\p{L}' -]+", 'title' => 'Username waa xarfo kaliya. Number ama symbol lama ogola.']); ?>
        <?php echo ui_input('email', 'Email', 'email', $editEmployee['email'], 'e.g. maxamed@example.com', true, '', ['autocomplete' => 'off']); ?>
        <?php echo ui_input('phone', 'Phone', 'text', $editEmployee['phone'] ?? '', '061xxxxxxx', false, '', ['autocomplete' => 'off', 'inputmode' => 'numeric', 'pattern' => '\d{6,20}', 'title' => 'Phone number waa number kaliya.']); ?>
        <?php echo ui_input('password', 'New Password (optional)', 'password', '', 'Leave blank to keep current password', false, '', ['autocomplete' => 'new-password']); ?>

        <div class="driver-payroll-fields">
            <?php echo ui_select('salary_type', 'Salary Type', ['Monthly' => 'Monthly', 'Per Delivery' => 'Per Delivery'], $editEmployee['salary_type']); ?>
        </div>
        <div class="driver-payroll-fields salary-monthly-wrap">
            <?php echo ui_input('basic_salary', 'Basic Salary', 'number', (string)$editEmployee['basic_salary'], '0', true, 'salary-monthly-field', ['min' => '0', 'step' => '0.01', 'autocomplete' => 'off']); ?>
        </div>
        <div class="ui-field role-driver-fields" style="<?php echo (($editEmployee['role_name'] ?? 'Admin') === 'Driver') ? '' : 'display:none;'; ?>">
            <label for="license_no">License Number</label>
            <input type="text" id="license_no" name="license_no" value="<?php echo htmlspecialchars($editEmployee['license_no'] ?? ''); ?>" placeholder="required for driver" class="ui-input" autocomplete="off">
        </div>
        <div class="ui-field role-driver-fields" style="<?php echo (($editEmployee['role_name'] ?? 'Admin') === 'Driver') ? '' : 'display:none;'; ?>">
            <label for="license_expiry">License Expiry</label>
            <input type="date" id="license_expiry" name="license_expiry" value="<?php echo htmlspecialchars($editEmployee['license_expiry'] ?? ''); ?>" class="ui-input" autocomplete="off">
        </div>
        <?php echo ui_select('status', 'Status', ['Active' => 'Active', 'Inactive' => 'Inactive'], $editEmployee['status']); ?>
        <?php echo ui_input('notes', 'Notes', 'text', $editEmployee['notes'] ?? '', 'optional', false, '', ['autocomplete' => 'off']); ?>
        <div class="ui-full"><?php echo ui_button('Update Employee', 'update_employee'); ?></div>
    </form>
</section>
<?php endif; ?>

<style>
.driver-rating-deliveries {
    display: flex;
    flex-direction: column;
    gap: 4px;
}
.driver-rating-row {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 0.88rem;
}
.rating-stars {
    font-weight: 700;
    color: var(--text);
    display: inline-flex;
    align-items: center;
    gap: 3px;
}
.star-active {
    color: #ff9800;
    font-size: 1.05rem;
    line-height: 1;
}
.star-inactive {
    color: #e0e0e0;
    font-size: 1.05rem;
    line-height: 1;
}
.reviews-count {
    color: var(--muted);
    font-size: 0.78rem;
}
.driver-deliveries-row {
    display: flex;
    align-items: center;
}
.deliveries-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: rgba(34, 197, 94, 0.08);
    color: #16a34a;
    padding: 3px 8px;
    border-radius: 6px;
    font-size: 0.76rem;
    font-weight: 500;
    border: 1px solid rgba(34, 197, 94, 0.15);
}
.deliveries-badge i {
    font-size: 0.82rem;
    margin-top: 1px;
}
</style>

<section class="card">
    <h3>Employees</h3>
    <table>
        <thead><tr><th>Code</th><th>Name</th><th>Email</th><th>Role</th><th>Hire Date</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($employees as $row): ?>
            <tr>
                <td><?php echo htmlspecialchars($row['employee_code']); ?></td>
                <td><?php echo htmlspecialchars($row['full_name']); ?></td>
                <td><?php echo htmlspecialchars($row['email']); ?></td>
                <td><?php echo htmlspecialchars($row['role_name']); ?></td>
                <td><?php echo htmlspecialchars((string)($row['hire_date'] ?? '-')); ?></td>
                <td><?php echo ui_status_badge((string)$row['status']); ?></td>
                <td>
                    <?php 
                    echo ui_action_icons(
                        '',
                        '/biyo-system/admin/employees?edit=' . (int)$row['employee_id'],
                        '/biyo-system/admin/employees?view=' . (int)$row['employee_id']
                    ); 
                    ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$employees): ?>
            <tr><td colspan="7">No employees found for selected filters.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    <?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
</section>
</section>

<!-- Rating modal removed from admin as per request -->

<script>
document.addEventListener('DOMContentLoaded', function() {
    const numericInputs = document.querySelectorAll('input[name="license_no"], input[name="basic_salary"]');
    numericInputs.forEach(input => {
        input.addEventListener('input', function(e) {
            const val = e.target.value;
            const cleaned = val.replace(/[^0-9.]/g, ''); // Allow numbers and dot for salary
            if (val !== cleaned) {
                e.target.value = cleaned;
            }
        });
    });

    const getFieldMessage = (input) => {
        let msg = input.closest('.ui-field')?.querySelector('.field-live-error');
        if (!msg) {
            msg = document.createElement('small');
            msg.className = 'field-live-error';
            msg.style.cssText = 'display:none;color:#dc2626;font-weight:700;margin-top:6px;';
            input.insertAdjacentElement('afterend', msg);
        }
        return msg;
    };

    const showFieldMessage = (input, message, options = {}) => {
        const msg = getFieldMessage(input);
        const { invalid = false, timeout = 2600 } = options;
        msg.textContent = message;
        msg.style.display = 'block';
        msg.dataset.liveWarning = invalid ? '0' : '1';
        input.setCustomValidity(invalid ? message : '');
        clearTimeout(msg._hideTimer);
        if (!invalid && timeout) {
            msg._hideTimer = setTimeout(() => {
                if (msg.dataset.liveWarning === '1') {
                    msg.style.display = 'none';
                }
            }, timeout);
        }
    };

    const clearFieldMessage = (input) => {
        const msg = input.closest('.ui-field')?.querySelector('.field-live-error');
        if (msg) {
            clearTimeout(msg._hideTimer);
            msg.style.display = 'none';
            msg.dataset.liveWarning = '0';
        }
        input.setCustomValidity('');
    };

    const filterInputChars = (input, allowedCharRegex, message) => {
        const value = input.value;
        const cleaned = Array.from(value).filter((char) => allowedCharRegex.test(char)).join('');
        if (value !== cleaned) {
            input.value = cleaned;
            showFieldMessage(input, message, { invalid: false });
            return false;
        }
        clearFieldMessage(input);
        return true;
    };

    document.querySelectorAll('input[name="full_name"]').forEach((input) => {
        input.addEventListener('input', () => {
            filterInputChars(input, /^[\p{L}' -]$/u, 'Halkaan lama ogola number, dhibic, ama symbol. Geli xarfo kaliya.');
        });
    });

    document.querySelectorAll('input[name="username"]').forEach((input) => {
        input.addEventListener('input', () => {
            filterInputChars(input, /^[\p{L}' -]$/u, 'Username-ka halkaan wuxuu aqbalayaa xarfo kaliya. Number iyo symbol lama ogola.');
        });
    });

    document.querySelectorAll('input[name="phone"]').forEach(input => {
        input.setAttribute('inputmode', 'numeric');
        input.addEventListener('input', function() {
            const clean = filterInputChars(input, /^\d$/, 'Phone number waa number kaliya. Qoraal, xaraf, ama symbol lama ogola.');
            if (!clean) return;
            if (input.value !== '' && !/^\d{6,20}$/.test(input.value)) {
                showFieldMessage(input, 'Phone number waa inuu noqdaa 6 ilaa 20 digit.', { invalid: true, timeout: 0 });
            }
        });
        input.addEventListener('blur', function() {
            if (input.value === '' || /^\d{6,20}$/.test(input.value)) {
                clearFieldMessage(input);
            }
        });
    });
    // Rating logic removed from admin

    const clearNewEmployeeCredentials = () => {
        const modal = document.getElementById('employeeModal');
        if (!modal) return;
        modal.querySelectorAll('input[name="username"], input[name="password"]').forEach((input) => {
            input.value = '';
        });
    };
    clearNewEmployeeCredentials();
    document.querySelectorAll('[data-open-modal="employeeModal"]').forEach((button) => {
        button.addEventListener('click', () => setTimeout(clearNewEmployeeCredentials, 50));
    });

    const validationDialog = document.getElementById('employeeValidationDialog');
    const validationMessage = document.getElementById('employeeValidationMessage');
    const validationOk = document.getElementById('employeeValidationOk');
    let validationFocusTarget = null;

    const showValidationDialog = (message, focusTarget = null) => {
        if (!validationDialog || !validationMessage) return;
        validationMessage.textContent = message;
        validationFocusTarget = focusTarget;
        validationDialog.classList.add('show');
        validationDialog.setAttribute('aria-hidden', 'false');
        if (validationOk) {
            validationOk.focus();
        }
    };

    const closeValidationDialog = () => {
        if (!validationDialog) return;
        validationDialog.classList.remove('show');
        validationDialog.setAttribute('aria-hidden', 'true');
        if (validationFocusTarget) {
            validationFocusTarget.focus();
            validationFocusTarget = null;
        }
    };

    if (validationOk) {
        validationOk.addEventListener('click', closeValidationDialog);
    }
    if (validationDialog) {
        validationDialog.addEventListener('click', (event) => {
            if (event.target === validationDialog) {
                closeValidationDialog();
            }
        });
    }
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && validationDialog && validationDialog.classList.contains('show')) {
            closeValidationDialog();
        }
    });

    const syncEmployeeForm = (form) => {
        const roleSelect = form.querySelector('select[name="role_name"]');
        const salarySelect = form.querySelector('select[name="salary_type"]');
        const isDriver = roleSelect && roleSelect.value === 'Driver';
        const isPerDelivery = salarySelect && salarySelect.value === 'Per Delivery';

        form.querySelectorAll('.driver-payroll-fields').forEach((field) => {
            field.style.display = isDriver ? '' : 'none';
            field.querySelectorAll('input, select').forEach((input) => {
                input.disabled = !isDriver;
            });
        });

        form.querySelectorAll('.role-driver-fields').forEach((field) => {
            field.style.display = isDriver ? '' : 'none';
            field.querySelectorAll('input, select').forEach((input) => {
                if (input.name === 'license_no' || input.name === 'license_expiry') {
                    input.required = isDriver;
                }
                input.disabled = !isDriver;
            });
        });

        const monthlyInput = form.querySelector('.salary-monthly-field');
        if (monthlyInput) {
            const wrapper = monthlyInput.closest('.salary-monthly-wrap') || monthlyInput.closest('.ui-field');
            if (wrapper) wrapper.style.display = (isDriver && !isPerDelivery) ? '' : 'none';
            monthlyInput.disabled = !isDriver || isPerDelivery;
            monthlyInput.required = isDriver && !isPerDelivery;
        }
    };

    document.querySelectorAll('.employee-form').forEach((form) => {
        form.querySelectorAll('select[name="role_name"], select[name="salary_type"]').forEach((select) => {
            select.addEventListener('change', () => syncEmployeeForm(form));
        });

        const parseJsonList = (value) => {
            try {
                const parsed = JSON.parse(value || '[]');
                return Array.isArray(parsed) ? parsed : [];
            } catch (error) {
                return [];
            }
        };

        const validateUniqueIdentity = (showWarning = false, target = null) => {
            const usernameInput = form.querySelector('input[name="username"]');
            const emailInput = form.querySelector('input[name="email"]');
            const existingUsernames = parseJsonList(form.dataset.existingUsernames).map((item) => String(item).toLowerCase());
            const existingEmails = parseJsonList(form.dataset.existingEmails).map((item) => String(item).toLowerCase());
            const currentUsername = String(form.dataset.currentUsername || '').toLowerCase();
            const currentEmail = String(form.dataset.currentEmail || '').toLowerCase();
            const username = usernameInput ? usernameInput.value.trim().toLowerCase() : '';
            const email = emailInput ? emailInput.value.trim().toLowerCase() : '';

            if (username && username !== currentUsername && existingUsernames.includes(username)) {
                if (showWarning) showValidationDialog('Username-kan hore ayuu u jiraa. Fadlan dooro username kale.', target || usernameInput);
                return false;
            }
            if (email && email !== currentEmail && existingEmails.includes(email)) {
                if (showWarning) showValidationDialog('Email-kan hore ayuu u jiraa. Fadlan isticmaal email kale.', target || emailInput);
                return false;
            }
            return true;
        };

        const validateLicenseExpiry = (showWarning = false) => {
            const roleSelect = form.querySelector('select[name="role_name"]');
            const expiryInput = form.querySelector('input[name="license_expiry"]');
            const minExpiry = form.dataset.minLicenseExpiry;
            if (roleSelect && roleSelect.value === 'Driver' && expiryInput && minExpiry) {
                if (!expiryInput.value || expiryInput.value < minExpiry) {
                    const message = 'License expiry waa inuu ka harsan yahay ugu yaraan 3 bilood. Fadlan dooro ' + minExpiry + ' ama taariikh ka dambeysa.';
                    if (showWarning) {
                        showValidationDialog(message, expiryInput);
                    }
                    return false;
                }
            }
            return true;
        };

        const expiryInput = form.querySelector('input[name="license_expiry"]');
        if (expiryInput) {
            expiryInput.removeAttribute('min');
            expiryInput.addEventListener('change', () => validateLicenseExpiry(true));
        }
        ['username', 'email'].forEach((fieldName) => {
            const input = form.querySelector(`input[name="${fieldName}"]`);
            if (input) {
                input.addEventListener('blur', () => validateUniqueIdentity(true, input));
            }
        });

        form.addEventListener('submit', (event) => {
            if (!validateUniqueIdentity(true) || !validateLicenseExpiry(true)) {
                event.preventDefault();
            }
        });

        syncEmployeeForm(form);
    });
});
</script>
<?php
$content = ob_get_clean();
$pageTitle = 'Employees';
$activePage = 'employees';
require __DIR__ . '/../includes/admin_layout.php';
?>




