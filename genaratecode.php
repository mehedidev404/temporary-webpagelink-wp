function generate_temp_gallery_link($user_email) {
    $expire_time = time() + (7 * 24 * 60 * 60); // 7 days from now
    
    // Create a secure token
    $token = hash('sha256', $user_email . $expire_time . wp_salt());
    
    // Build the temporary link pointing to your actual gallery page
    $gallery_url = home_url('/gallery/'); // Change this to your actual gallery page URL
    
    $link = add_query_arg([
        'temp_access' => 1,
        'token' => $token,
        'exp' => $expire_time,
        'email' => base64_encode($user_email)
    ], $gallery_url);
    
    return $link;
}

// Simple authentication check - runs before page loads
add_action('template_redirect', function() {
    // Only check on the gallery page when temp_access parameters are present
    if (isset($_GET['temp_access']) && isset($_GET['token']) && isset($_GET['exp']) && isset($_GET['email'])) {
        
        $exp = intval($_GET['exp']);
        $token = sanitize_text_field($_GET['token']);
        $encoded_email = sanitize_text_field($_GET['email']);
        
        // Decode the email
        $user_email = base64_decode($encoded_email);
        
        // Validate email format
        if (!filter_var($user_email, FILTER_VALIDATE_EMAIL)) {
            wp_die('Invalid access link.', 'Access Denied', ['response' => 403]);
        }
        
        // Check if link has expired
        if ($exp < time()) {
            wp_die('Sorry, this gallery link has expired. Links are valid for 7 days only.', 'Link Expired', ['response' => 410]);
        }
        
        // Generate expected token for validation
        $expected_token = hash('sha256', $user_email . $exp . wp_salt());
        
        // Validate token
        if (!hash_equals($token, $expected_token)) {
            wp_die('Invalid or tampered link.', 'Access Denied', ['response' => 403]);
        }
        
        // If we reach here, access is valid
        // Set a session flag to remember this user has valid access
        if (!session_id()) {
            session_start();
        }
        $_SESSION['temp_gallery_access'] = true;
        $_SESSION['temp_gallery_expires'] = $exp;
        $_SESSION['temp_gallery_email'] = $user_email;
        
        // Clean redirect to the same page without the parameters
        $clean_url = remove_query_arg(['temp_access', 'token', 'exp', 'email']);
        wp_redirect($clean_url);
        exit;
    }
});

// Add a notice at the top of the gallery page for temporary access users
add_action('wp_head', function() {
    if (!session_id()) {
        session_start();
    }
    
    // Check if user has temporary access and is on gallery page
    if (isset($_SESSION['temp_gallery_access']) && is_page('gallery')) { // Change 'gallery' to your page slug
        ?>
        <style>
        .temp-gallery-notice {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px 20px;
            margin: 0;
            text-align: center;
            position: relative;
            z-index: 9999;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .temp-gallery-notice strong {
            font-size: 1.1em;
        }
        .temp-gallery-notice small {
            display: block;
            margin-top: 5px;
            opacity: 0.9;
        }
        </style>
        <?php
    }
});

// Display the notice in the page content
add_action('wp_footer', function() {
    if (!session_id()) {
        session_start();
    }
    
    // Check if user has temporary access and is on gallery page
    if (isset($_SESSION['temp_gallery_access']) && is_page('gallery')) { // Change 'gallery' to your page slug
        $expires = $_SESSION['temp_gallery_expires'];
        ?>
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            var notice = document.createElement('div');
            notice.className = 'temp-gallery-notice';
            notice.innerHTML = '<strong>🎨 Exclusive Gallery Access</strong><small>This access expires on <?php echo date("F j, Y \\a\\t g:i A", $expires); ?></small>';
            
            // Insert at the top of the page
            var body = document.body;
            body.insertBefore(notice, body.firstChild);
        });
        </script>
        <?php
    }
});

// Protect the gallery page - only allow access with valid session or if user is logged in
add_action('template_redirect', function() {
    // Only protect the gallery page
    if (is_page('gallery')) { // Change 'gallery' to your page slug
        
        if (!session_id()) {
            session_start();
        }
        
        // Allow access if user is logged in (for admin/registered users)
        if (is_user_logged_in()) {
            return;
        }
        
        // Allow access if user has valid temporary access
        if (isset($_SESSION['temp_gallery_access'])) {
            // Check if access has expired
            if (time() > $_SESSION['temp_gallery_expires']) {
                unset($_SESSION['temp_gallery_access']);
                unset($_SESSION['temp_gallery_expires']);
                unset($_SESSION['temp_gallery_email']);
                wp_die('Your gallery access has expired.', 'Access Expired', ['response' => 410]);
            }
            return; // Access is valid
        }
        
        // No valid access - show access denied
        wp_die('This gallery requires special access. Please use the link provided in your email.', 'Access Required', ['response' => 403]);
    }
});

// Create shortcode for Gravity Forms notifications
function temp_gallery_link_shortcode($atts) {
    $atts = shortcode_atts([
        'email' => ''
    ], $atts);
    
    if (empty($atts['email'])) {
        return '[Error: No email provided for gallery link]';
    }
    
    return generate_temp_gallery_link($atts['email']);
}
add_shortcode('temp_gallery_link', 'temp_gallery_link_shortcode');

// Allow shortcodes in Gravity Forms notifications
add_filter('gform_replace_merge_tags', function($text, $form, $entry) {
    return do_shortcode($text);
}, 10, 3);

// Custom merge tag for Gravity Forms
add_filter('gform_replace_merge_tags', function($text, $form, $entry, $url_encode, $esc_html, $nl2br, $format) {
    if (strpos($text, '{temp_gallery_link}') !== false) {
        // Get email from entry
        $email = '';
        foreach ($form['fields'] as $field) {
            if ($field->type == 'email') {
                $email = rgar($entry, $field->id);
                break;
            }
        }
        
        if (!empty($email)) {
            $gallery_link = generate_temp_gallery_link($email);
            $text = str_replace('{temp_gallery_link}', $gallery_link, $text);
        } else {
            $text = str_replace('{temp_gallery_link}', '[Error: No email field found in form]', $text);
        }
    }
    
    return $text;
}, 20, 7);

// Optional: Clear expired sessions (cleanup)
add_action('wp_login', function() {
    if (!session_id()) {
        session_start();
    }
    // Clear any temporary access when user logs in
    unset($_SESSION['temp_gallery_access']);
    unset($_SESSION['temp_gallery_expires']);
    unset($_SESSION['temp_gallery_email']);
});
