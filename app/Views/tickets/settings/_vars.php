<?php /** Panel μεταβλητών (κοινή λίστα, με αναζήτηση και δείγμα τιμής). Το περιεχόμενο φορτώνεται από /tickets/vars. */ ?>
<section class="card tk-vars-panel" data-tk-vars-panel>
    <div class="card-header"><h3>Μεταβλητές</h3><span class="muted small">Πατήστε για εισαγωγή στο πεδίο που γράφετε</span></div>
    <div class="card-body">
        <input class="input" type="search" placeholder="Αναζήτηση (π.χ. τηλέφωνο, συμβόλαιο, πεδίο)…" data-tk-vars-search aria-label="Αναζήτηση μεταβλητής">
        <p class="muted small">Φίλτρα: <code>{{ticket.created_at|date}}</code> · <code>{{contract.hourly_rate|money}}</code> · <code>{{contact.last_name|upper}}</code> · <code>{{contact.name|default:"πελάτη"}}</code>. Άγνωστη μεταβλητή μένει κενή.</p>
        <div class="eb-vars" data-tk-vars-list><p class="muted small">Φόρτωση…</p></div>
    </div>
</section>