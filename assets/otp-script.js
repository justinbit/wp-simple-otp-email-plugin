jQuery(document).ready(function ($) {
    const resendBtn = $("#seo-resend-btn");
    const timerMsg = $("#seo-timer-msg");
    const countdownSpan = $("#seo-countdown");

    // Check if there is an active countdown on page load
    let remainingTime = parseInt(countdownSpan.text());
    if (remainingTime > 0) {
        startTimer(remainingTime);
    }

    resendBtn.on("click", function (e) {
        e.preventDefault();
        const userId = $(this).data("user-id");
        const nonce = $(this).data("nonce");

        resendBtn.prop("disabled", true).text("Sending...");

        $.post(
            seoParams.ajaxurl,
            {
                action: "seo_resend_otp",
                user_id: userId,
                nonce: nonce,
            },
            function (response) {
                if (response.success) {
                    alert(response.data.message);
                    // Reset Timer based on server response
                    startTimer(response.data.new_wait);
                } else {
                    alert(response.data.message);
                    resendBtn.prop("disabled", false).text("Resend OTP");
                }
            }
        );
    });

    function startTimer(duration) {
        let timer = duration;
        resendBtn.prop("disabled", true);
        resendBtn.text("Resend OTP"); // Reset text from 'Sending...'

        // Show timer message
        timerMsg.html(
            'Please wait <span id="seo-countdown">' + timer + "</span>s to resend."
        );

        const interval = setInterval(function () {
            timer--;
            $("#seo-countdown").text(timer);

            if (timer <= 0) {
                clearInterval(interval);
                resendBtn.prop("disabled", false);
                timerMsg.empty();
            }
        }, 1000);
    }
});