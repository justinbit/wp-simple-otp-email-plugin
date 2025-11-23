<?php

declare(strict_types=1);

namespace SimpleEmailOTP;

use WP_User;
use WP_Error;

class OTP_Auth
{
    // Configurable via filter 'seo_otp_resend_interval'
    private int $resend_interval = 300; // 5 minutes in seconds
    private const OTP_EXPIRY = 600; // 10 minutes validity

    public function __construct()
    {
        // Hook into authentication. Priority 30 ensures WP has already validated creds.
        add_filter('authenticate', [$this, 'intercept_authentication'], 30, 3);

        // Ajax for resending OTP
        add_action('wp_ajax_seo_resend_otp', [$this, 'handle_resend_otp']);
        add_action('wp_ajax_nopriv_seo_resend_otp', [$this, 'handle_resend_otp']);

        // Enqueue scripts for the login page
        add_action('login_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    /**
     * Intercept the login process.
     *
     * @param null|WP_User|WP_Error $user
     * @param string $username
     * @param string $password
     * @return null|WP_User|WP_Error
     */
    public function intercept_authentication(
        null|WP_User|WP_Error $user,
        string                $username,
        string                $password
    ): null|WP_User|WP_Error
    {
        // 1. If previous auth failed, return the error (don't send OTP for bad creds)
        if ($user instanceof WP_Error || !($user instanceof WP_User)) {
            return $user;
        }

        // 2. Check if this is the OTP verification step (hidden field check)
        if (isset($_POST['seo_otp_code'])) {
            return $this->verify_otp($user, sanitize_text_field($_POST['seo_otp_code']));
        }

        // 3. If we are here, credentials are good, but no OTP provided yet.
        // Initiate OTP sequence.
        $this->start_otp_sequence($user);

        // We never return here because start_otp_sequence exits execution to show the form.
        return $user;
    }

    private function verify_otp(WP_User $user, string $input_otp): WP_User|WP_Error
    {
        $stored_hash = get_transient('seo_otp_hash_' . $user->ID);

        if (!$stored_hash || !wp_check_password($input_otp, $stored_hash)) {
            return new WP_Error('seo_invalid_otp', __('<strong>Error</strong>: The OTP provided is invalid or expired.', 'simple-email-otp'));
        }

        // Cleanup on success
        delete_transient('seo_otp_hash_' . $user->ID);
        delete_transient('seo_otp_last_sent_' . $user->ID);

        return $user; // Allow login to proceed
    }

    private function start_otp_sequence(WP_User $user): void
    {
        // Check rate limit before sending
        if (!$this->is_rate_limited($user->ID)) {
            $this->generate_and_send_otp($user);
        }

        // Render the OTP form and stop WP from setting login cookies yet
        $this->render_otp_form($user);
        exit;
    }

    private function generate_and_send_otp(WP_User $user): bool
    {
        $otp = (string)random_int(100000, 999999);

        // Store hashed OTP
        set_transient(
            'seo_otp_hash_' . $user->ID,
            wp_hash_password($otp),
            self::OTP_EXPIRY
        );

        // Set rate limit timestamp
        set_transient(
            'seo_otp_last_sent_' . $user->ID,
            time(),
            $this->get_resend_interval()
        );

        $subject = sprintf('Your Login OTP for %s', get_bloginfo('name'));
        $message = sprintf('Hello %s, your One-Time Password is: %s', $user->display_name, $otp);

        return wp_mail($user->user_email, $subject, $message);
    }

    private function render_otp_form(WP_User $user): void
    {
        // Load standard WP login header
        if (!function_exists('login_header')) {
            require_once ABSPATH . 'wp-login.php';
        }

        // Allow plugins to customize the interval
        $wait_time = $this->get_remaining_wait_time($user->ID);

        // Output the form
        login_header('Enter OTP', '', new WP_Error());
        ?>
        <form name="otpform" id="otpform" action="<?php echo esc_url(site_url('wp-login.php', 'login_post')); ?>"
              method="post">
            <p>
                <label for="seo_otp_code">Check your email for the code.<br/>
                    <input type="text" name="seo_otp_code" id="seo_otp_code" class="input" value="" size="20"
                           autocomplete="off" required/></label>
            </p>

            <!-- Preserve original login params -->
            <input type="hidden" name="log" value="<?php echo esc_attr($user->user_login); ?>"/>
            <input type="hidden" name="pwd" value="<?php echo esc_attr($_POST['pwd'] ?? ''); ?>"/>
            <?php if (isset($_POST['rememberme'])): ?>
                <input type="hidden" name="rememberme" value="forever"/>
            <?php endif; ?>

            <p class="submit">
                <input type="submit" name="wp-submit" id="wp-submit" class="button button-primary button-large"
                       value="Verify OTP"/>
            </p>

            <div class="seo-resend-wrapper" style="margin-top: 20px; text-align: center;">
                <button type="button" id="seo-resend-btn" class="button button-secondary"
                        data-user-id="<?php echo esc_attr((string)$user->ID); ?>"
                        data-nonce="<?php echo wp_create_nonce('seo_resend_otp_' . $user->ID); ?>"
                    <?php echo ($wait_time > 0) ? 'disabled' : ''; ?>>
                    Resend OTP
                </button>
                <p id="seo-timer-msg" style="margin-top:10px; font-size: 12px; color: #666;">
                    <?php if ($wait_time > 0): ?>
                        Please wait <span id="seo-countdown"><?php echo $wait_time; ?></span>s to resend.
                    <?php endif; ?>
                </p>
            </div>
        </form>
        <?php
        login_footer();
    }

    public function handle_resend_otp(): void
    {
        $user_id = (int)($_POST['user_id'] ?? 0);
        check_ajax_referer('seo_resend_otp_' . $user_id, 'nonce');

        $user = get_user_by('id', $user_id);
        if (!$user) {
            wp_send_json_error(['message' => 'User not found.']);
        }

        if ($this->is_rate_limited($user_id)) {
            $remaining = $this->get_remaining_wait_time($user_id);
            wp_send_json_error(['message' => "Please wait {$remaining} seconds."]);
        }

        if ($this->generate_and_send_otp($user)) {
            wp_send_json_success([
                'message' => 'OTP Resent!',
                'new_wait' => $this->get_resend_interval()
            ]);
        } else {
            wp_send_json_error(['message' => 'Failed to send email. Check server logs.']);
        }
    }

    private function is_rate_limited(int $user_id): bool
    {
        return $this->get_remaining_wait_time($user_id) > 0;
    }

    private function get_remaining_wait_time(int $user_id): int
    {
        $last_sent = get_transient('seo_otp_last_sent_' . $user_id);
        if (!$last_sent) {
            return 0;
        }

        $elapsed = time() - (int)$last_sent;
        $remaining = $this->get_resend_interval() - $elapsed;

        return max(0, $remaining);
    }

    private function get_resend_interval(): int
    {
        // Allow developers to change the 5-minute default
        return (int)apply_filters('seo_otp_resend_interval', $this->resend_interval);
    }

    public function enqueue_assets(): void
    {
        wp_enqueue_script('seo-otp-js', SEO_PLUGIN_URL . 'assets/otp-script.js', ['jquery'], '1.0.0', true);

        // Pass the default interval to JS so the timer matches the server config
        wp_localize_script('seo-otp-js', 'seoParams', [
            'ajaxurl' => admin_url('admin-ajax.php')
        ]);
    }
}