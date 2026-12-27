<form class="sendportal-signup" action="{{ $endpoint }}" method="post">
    <input type="hidden" name="workspace" value="{{ $token }}">
    <p>
        <label>E-mailadres
            <input type="email" name="email" required autocomplete="email">
        </label>
    </p>
    <p>
        <label>Voornaam
            <input type="text" name="first_name" autocomplete="given-name">
        </label>
    </p>
    <p>
        <label>Achternaam
            <input type="text" name="last_name" autocomplete="family-name">
        </label>
    </p>
    <p aria-hidden="true" style="position:absolute;left:-9999px;height:0;overflow:hidden">
        <label>Company
            <input type="text" name="company" tabindex="-1" autocomplete="off">
        </label>
    </p>
    <p>
        <button type="submit">Inschrijven</button>
    </p>
    <p class="sendportal-signup-status" role="status" hidden></p>
</form>
<script>
(function () {
    var form = document.currentScript.previousElementSibling;
    if (!form || form.tagName !== 'FORM') {
        return;
    }
    form.addEventListener('submit', function (event) {
        event.preventDefault();
        var status = form.querySelector('.sendportal-signup-status');
        fetch(form.action, {
            method: 'POST',
            headers: { 'Accept': 'application/json' },
            body: new FormData(form)
        }).then(function (response) {
            return response.json().then(function (data) {
                return { ok: response.ok, data: data };
            });
        }).then(function (result) {
            if (status) {
                status.hidden = false;
                status.textContent = (result.data && result.data.message)
                    ? result.data.message
                    : (result.ok ? 'Bedankt, je bent ingeschreven.' : 'Er ging iets mis. Probeer het later opnieuw.');
            }
            if (result.ok) {
                form.reset();
            }
        }).catch(function () {
            if (status) {
                status.hidden = false;
                status.textContent = 'Er ging iets mis. Probeer het later opnieuw.';
            }
        });
    });
})();
</script>
