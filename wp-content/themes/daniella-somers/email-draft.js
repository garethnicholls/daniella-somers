// Keep message contents off the server. No named fields or background requests.
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.ds-email-draft').forEach(function (form) {
        const recipient = document.querySelector('.ds-contact-links a[href^="mailto:"]');
        const status = form.querySelector('[role="status"]');
        const button = form.querySelector('input[type="submit"]');
        const fields = form.querySelectorAll('label input, label textarea');
        if (!recipient || fields.length !== 3) {
            status.textContent = 'Please use the email or telephone link to get in touch.';
            status.hidden = false;
            return;
        }
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            const to = recipient.getAttribute('href').split('?')[0];
            const [name, email, message] = Array.from(fields, field => field.value.trim());
            const body = 'Name: ' + name + '\r\nEmail: ' + email + '\r\n\r\n' + message;
            status.textContent = 'Press Send in your email app to finish. If it didn’t open, please email ' + to.slice(7) + ' directly or call the number shown.';
            status.hidden = false;
            window.location.href = to + '?subject=Counselling%20enquiry&body=' + encodeURIComponent(body);
        });
        button.disabled = false;
    });
});
