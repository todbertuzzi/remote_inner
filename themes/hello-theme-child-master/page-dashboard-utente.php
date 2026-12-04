<?php
/* Template Name: Dashboard Pro Membership */

// Evita che plugin/cache CDN servano una pagina utente a un altro utente.
if (!defined('DONOTCACHEPAGE')) {
    define('DONOTCACHEPAGE', true);
}
if (function_exists('nocache_headers')) {
    nocache_headers();
}

if (!is_user_logged_in()) {
    wp_redirect(wp_login_url());
    exit;
}

$current_user = wp_get_current_user();

// Gate: questa dashboard deve essere accessibile solo ad utenti con abbonamento attivo.
// (Gli admin possono entrare comunque.)
if (!function_exists('pmpro_getMembershipLevelForUser')) {
    status_header(500);
    get_header();
    ?>
    <main id="content" class="site-main">
        <div class="dashboard-pro">
            <h1><?php echo esc_html__('Gestione Abbonamento', 'hello-elementor-child'); ?></h1>
            <p><?php echo esc_html__('Il sistema abbonamenti non risulta disponibile in questo momento.', 'hello-elementor-child'); ?></p>
        </div>
    </main>
    <?php
    get_footer();
    exit;
}

$membership_level = pmpro_getMembershipLevelForUser($current_user->ID);
$user_access_tier = function_exists('ipt_get_user_access_tier')
    ? ipt_get_user_access_tier($current_user->ID)
    : '';

if ((empty($membership_level) || $user_access_tier === '') && !current_user_can('manage_options')) {
    status_header(403);

    $levels_url = function_exists('pmpro_url') ? pmpro_url('levels') : home_url('/');

    get_header();
    ?>
    <main id="content" class="site-main">
        <div class="dashboard-pro">
            <h2><?php echo esc_html__('Accesso riservato', 'hello-elementor-child'); ?></h2>
            <p><?php echo esc_html__('Questa pagina è disponibile solo per utenti con un abbonamento attivo.', 'hello-elementor-child'); ?></p>
            <p><a href="<?php echo esc_url($levels_url); ?>"><?php echo esc_html__('Vai ai piani di abbonamento', 'hello-elementor-child'); ?></a></p>
        </div>
    </main>
    <?php
    get_footer();
    exit;
}

$can_manage_scrivania = function_exists('scrivania_user_can_create_session')
    && scrivania_user_can_create_session($current_user->ID);

$allowed_content_tiers = function_exists('ipt_get_allowed_access_tiers')
    ? ipt_get_allowed_access_tiers($current_user->ID)
    : array();
$limite_giochi = $user_access_tier === 'welcome' ? 1 : -1;

$giochi = [];
$giochi_query_args = [
    'post_type' => 'gioco',
    'posts_per_page' => $limite_giochi,
    'orderby' => 'date',
    'order' => 'DESC',
];
if (!empty($allowed_content_tiers)) {
    $giochi_query_args['tax_query'] = [
        [
            'taxonomy' => 'categoria_giochi',
            'field' => 'slug',
            'terms' => $allowed_content_tiers,
            'operator' => 'IN',
        ]
    ];
} else {
    $giochi_query_args['post__in'] = [0];
}
$giochi_query = new WP_Query($giochi_query_args);
if ($giochi_query->have_posts()) {
    while ($giochi_query->have_posts()) {
        $giochi_query->the_post();
        if (!function_exists('ipt_user_can_access_content') || !ipt_user_can_access_content($current_user->ID, get_the_ID())) {
            continue;
        }

        $game_title = trim((string) get_field('titolo_gioco', get_the_ID()));
        if ($game_title === '') {
            $game_title = get_the_title();
        }

        $giochi[] = [
            'id' => get_the_ID(),
            'title' => $game_title,
        ];
    }
    wp_reset_postdata();
}

$corsi = [];
$corsi_query_args = [
    'post_type' => 'courses',
    'posts_per_page' => -1,
];
if (!empty($allowed_content_tiers)) {
    $corsi_query_args['tax_query'] = [
        [
            'taxonomy' => 'course-category',
            'field' => 'slug',
            'terms' => $allowed_content_tiers,
            'operator' => 'IN',
        ]
    ];
} else {
    $corsi_query_args['post__in'] = [0];
}
$corsi_query = new WP_Query($corsi_query_args);
if ($corsi_query->have_posts()) {
    while ($corsi_query->have_posts()) {
        $corsi_query->the_post();
        if (!function_exists('ipt_user_can_access_content') || !ipt_user_can_access_content($current_user->ID, get_the_ID())) {
            continue;
        }

        $corsi[] = [
            'id' => get_the_ID(),
            'titolo' => get_the_title(),
            'link' => get_permalink(),
        ];
    }
    wp_reset_postdata();
}

get_header(); ?>

<main id="content" class="site-main">
    <div class="dashboard-pro">
        <h2><?php echo esc_html__('Gestione Abbonamento', 'hello-elementor-child'); ?></h2>

        <p class="dashboard-user-summary">
            <strong><?php echo esc_html__('Sei loggato come:', 'hello-elementor-child'); ?></strong>
            <?php echo esc_html($current_user->user_email); ?> (ID <?php echo intval($current_user->ID); ?>)
        </p>

        <div class="pmpro-membership-tabs" role="tablist" aria-label="<?php echo esc_attr__('Gestione Abbonamento', 'hello-elementor-child'); ?>">
            <button type="button" class="active" role="tab" data-tab-target="attivita" aria-selected="true" onclick="toggleTab('attivita')"><?php echo esc_html__('📄 Attività', 'hello-elementor-child'); ?></button>
            <button type="button" role="tab" data-tab-target="rubrica-contatti" aria-selected="false" onclick="toggleTab('rubrica-contatti')"><?php echo esc_html__('📄 Rubrica Contatti', 'hello-elementor-child'); ?></button>
            <?php if ($can_manage_scrivania): ?>
            <button type="button" role="tab" data-tab-target="gestione-inviti" aria-selected="false" onclick="toggleTab('gestione-inviti')"><?php echo esc_html__('📄 Gestione inviti', 'hello-elementor-child'); ?></button>
            <?php endif; ?>
            <button type="button" role="tab" data-tab-target="membership-info" aria-selected="false" onclick="toggleTab('membership-info')"><?php echo esc_html__('📄 Dettagli Abbonamento', 'hello-elementor-child'); ?></button>
            <button type="button" role="tab" data-tab-target="invoice-history" aria-selected="false" onclick="toggleTab('invoice-history')"><?php echo esc_html__('💳 Storico Pagamenti', 'hello-elementor-child'); ?></button>
            <button type="button" role="tab" data-tab-target="change-level" aria-selected="false" onclick="toggleTab('change-level')"><?php echo esc_html__('🔁 Cambia Piano', 'hello-elementor-child'); ?></button>
            <button type="button" role="tab" data-tab-target="cancel-membership" aria-selected="false" onclick="toggleTab('cancel-membership')"><?php echo esc_html__('❌ Disdici Abbonamento', 'hello-elementor-child'); ?></button>
        </div>

        <div id="attivita" class="pmpro-tab-content" role="tabpanel" aria-hidden="false">
            <h3><?php echo esc_html__('Giochi disponibili', 'hello-elementor-child'); ?></h3>
            <?php if (!empty($giochi)) : ?>
                <div class="dashboard-content-list dashboard-games">
                    <?php foreach ($giochi as $gioco): ?>
                        <div class="dashboard-content-row">
                            <div class="dashboard-content-info">
                                <span class="dashboard-content-title">
                                    <?php echo esc_html($gioco['title']); ?>
                                </span>
                            </div>

                            <div class="dashboard-content-actions">
                                <form class="dashboard-game-preview-form" action="<?php echo esc_url(get_permalink($gioco['id'])); ?>" method="get">
                                    <button
                                        type="submit"
                                        class="dashboard-content-invite dashboard-content-preview"
                                        aria-label="<?php echo esc_attr(__('Anteprima: ', 'hello-elementor-child') . $gioco['title']); ?>"
                                    >
                                        <?php echo esc_html__('Anteprima', 'hello-elementor-child'); ?>
                                    </button>
                                </form>
                                <button
                                    type="button"
                                    class="dashboard-content-invite open-invite-modal"
                                    data-gioco-id="<?php echo intval($gioco['id']); ?>"
                                    data-gioco-title="<?php echo esc_attr($gioco['title']); ?>"
                                >
                                    <?php echo esc_html__('Invita', 'hello-elementor-child'); ?>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else : ?>
                <p><?php echo esc_html__('Non ci sono giochi disponibili.', 'hello-elementor-child'); ?></p>
            <?php endif; ?>

            <h3><?php echo esc_html__('Corsi disponibili', 'hello-elementor-child'); ?></h3>
            <?php if (!empty($corsi)) : ?>
                <div class="dashboard-content-list dashboard-courses">
                    <?php foreach ($corsi as $corso): ?>
                        <div class="dashboard-content-row">
                            <div class="dashboard-content-info">
                                <span class="dashboard-content-title">
                                    <?php echo esc_html($corso['titolo']); ?>
                                </span>
                            </div>

                            <div class="dashboard-content-actions">
                                <a href="<?php echo esc_url($corso['link']); ?>" class="dashboard-content-link">
                                    <?php echo esc_html__('Vai al corso', 'hello-elementor-child'); ?>
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else : ?>
                <p><?php echo esc_html__('Non ci sono corsi disponibili.', 'hello-elementor-child'); ?></p>
            <?php endif; ?>

            <?php if ($can_manage_scrivania): ?>
            <h3><?php echo esc_html__('Tool Scrivania', 'hello-elementor-child'); ?></h3>
            <a href="/tool-scrivania"><?php echo esc_html__('Vai alla Scrivania', 'hello-elementor-child'); ?></a>
            <button id="openScrivaniaModal"><?php echo esc_html__('Invita al Tool', 'hello-elementor-child'); ?></button>

            <?php endif; ?>

            <?php if (in_array($user_access_tier, array('gold', 'admin'), true)): ?>
                <h3><?php echo esc_html__('Contenuti Extra (solo Gold)', 'hello-elementor-child'); ?></h3>
                <a href="/area-gold/" class="dashboard-content-link">
                    <?php echo esc_html__('Vai ai contenuti extra', 'hello-elementor-child'); ?>
                </a>
            <?php endif; ?>
        </div>

        <div id="rubrica-contatti" class="pmpro-tab-content" role="tabpanel" aria-hidden="true" hidden>
            <h3><?php echo esc_html__('Aggiungi Contatto', 'hello-elementor-child'); ?></h3>
            <form id="aggiungiContattoForm" action="#" method="post">
                <input type="text" id="contatto_nome" name="nome" placeholder="<?php echo esc_attr__('Nome', 'hello-elementor-child'); ?>" required>
                <input type="email" id="contatto_email" name="email" placeholder="<?php echo esc_attr__('Email', 'hello-elementor-child'); ?>" required>
                <button id="addContact" type="submit"><?php echo esc_html__('Aggiungi contatto', 'hello-elementor-child'); ?></button>
            </form>
            <div id="rubrica_msg"></div>

            <h3><?php echo esc_html__('Rubrica', 'hello-elementor-child'); ?></h3>
            <div id="rubricaContatti">
                <p><?php echo esc_html__('Caricamento contatti...', 'hello-elementor-child'); ?></p>
            </div>
        </div>

        <?php if ($can_manage_scrivania): ?>
        <div id="gestione-inviti" class="pmpro-tab-content" role="tabpanel" aria-hidden="true" hidden>
            <h3><?php echo esc_html__('Gestione Inviti (Scrivania)', 'hello-elementor-child'); ?></h3>

            <div class="scrivania-invites-toolbar">
                <div>
                    <label class="scrivania-session-label" for="scrivaniaSessionSelect"><?php echo esc_html__('Sessione:', 'hello-elementor-child'); ?></label>
                    <select id="scrivaniaSessionSelect"></select>
                </div>

                <a id="scrivaniaOpenToolLink" href="#" target="_blank" rel="noopener noreferrer" hidden><?php echo esc_html__('Apri la sessione', 'hello-elementor-child'); ?></a>

                <button id="openScrivaniaModalFromInvites" type="button"><?php echo esc_html__('Invita al Tool', 'hello-elementor-child'); ?></button>
                <button id="scrivaniaInvitesRefresh" type="button"><?php echo esc_html__('Aggiorna elenco', 'hello-elementor-child'); ?></button>
            </div>

            <div id="scrivaniaInvitesMsg" class="dashboard-message-region" aria-live="polite"></div>

            <div id="scrivaniaInvitesTableWrap">
                <p><?php echo esc_html__('Caricamento inviti...', 'hello-elementor-child'); ?></p>
            </div>
        </div>

        <?php endif; ?>

        <div id="membership-info" class="pmpro-tab-content" role="tabpanel" aria-hidden="true" hidden>
            <h3><?php echo esc_html__('Dettagli Attuali', 'hello-elementor-child'); ?></h3>
            <?php echo do_shortcode('[pmpro_account sections="membership"]'); ?>
        </div>

        <div id="invoice-history" class="pmpro-tab-content" role="tabpanel" aria-hidden="true" hidden>
            <h3><?php echo esc_html__('Storico Fatture', 'hello-elementor-child'); ?></h3>
            <?php echo do_shortcode('[pmpro_account sections="invoices"]'); ?>
        </div>

        <div id="change-level" class="pmpro-tab-content" role="tabpanel" aria-hidden="true" hidden>
            <h3><?php echo esc_html__('Cambia Piano', 'hello-elementor-child'); ?></h3>
            <p><a href="<?php echo esc_url(pmpro_url('levels')); ?>"><?php echo esc_html__('Vai alla pagina cambio piano', 'hello-elementor-child'); ?></a></p>
        </div>

        <div id="cancel-membership" class="pmpro-tab-content" role="tabpanel" aria-hidden="true" hidden>
            <h3><?php echo esc_html__('Disdici Abbonamento', 'hello-elementor-child'); ?></h3>
            <p><a href="<?php echo esc_url(pmpro_url('cancel')); ?>"><?php echo esc_html__('Vai alla pagina disdetta', 'hello-elementor-child'); ?></a></p>
        </div>
    </div>
</main>

<?php
$scrivania_deck_options = function_exists('scrivania_get_deck_options')
    ? scrivania_get_deck_options()
    : (function_exists('gim_get_scrivania_deck_options')
        ? gim_get_scrivania_deck_options()
    : array(
        array('id' => 0, 'label' => __('Mazzo 0', 'hello-elementor-child'), 'description' => __('Verticale', 'hello-elementor-child'), 'preview_url' => ''),
        array('id' => 1, 'label' => __('Mazzo 1', 'hello-elementor-child'), 'description' => __('Orizzontale 4/3', 'hello-elementor-child'), 'preview_url' => ''),
    ));
$scrivania_initial_deck = !empty($scrivania_deck_options)
    ? reset($scrivania_deck_options)
    : array('id' => '', 'label' => '', 'description' => '', 'preview_url' => '');
?>

<section id="inviteModal" class="dashboard-modal" role="dialog" aria-modal="true" aria-labelledby="inviteModalTitle" data-invite-kind="game" hidden>
    <header class="invite-header">
        <div><p class="invite-eyebrow"><?php echo esc_html__('Giochi', 'hello-elementor-child'); ?></p><h2 id="inviteModalTitle" tabindex="-1"><?php echo esc_html__('Invita al gioco', 'hello-elementor-child'); ?></h2>
        <p class="invite-subtitle" id="modalGiocoTitle"></p></div>
        <button type="button" class="invite-close" data-invite-close aria-label="<?php echo esc_attr__('Chiudi la finestra', 'hello-elementor-child'); ?>">×</button>
    </header>
    <div class="invite-body">
        <form id="gameInviteForm" class="invite-form" novalidate>
            <div class="invite-contacts">
                <div class="invite-section-heading"><label for="inviteModalSearch"><?php echo esc_html__('Partecipante', 'hello-elementor-child'); ?></label><span class="invite-count" aria-live="polite"><?php echo esc_html__('0 selezionati', 'hello-elementor-child'); ?></span></div>
                <p class="invite-hint"><?php echo esc_html__('Seleziona un contatto dalla rubrica.', 'hello-elementor-child'); ?></p>
                <input id="inviteModalSearch" class="invite-search" type="search" placeholder="<?php echo esc_attr__('Cerca nome o email', 'hello-elementor-child'); ?>" autocomplete="off" aria-controls="contattiModalList">
                <div id="contattiModalList" class="invite-contact-list" role="group" aria-label="<?php echo esc_attr__('Contatti da invitare', 'hello-elementor-child'); ?>" aria-describedby="inviteModalContactsError"><p><?php echo esc_html__('Caricamento contatti…', 'hello-elementor-child'); ?></p></div>
                <p class="invite-no-results" hidden><?php echo esc_html__('Nessun contatto corrisponde alla ricerca.', 'hello-elementor-child'); ?></p>
                <p id="inviteModalContactsError" class="invite-field-error"></p>
            </div>
            <div class="invite-settings"><input type="hidden" id="modalGiocoId"></div>
        </form>
        <div class="invite-error" role="alert" hidden></div>
        <div class="invite-result" hidden></div>
    </div>
    <footer class="invite-footer">
        <span class="invite-footer-note"><?php echo esc_html__('Il contatto riceverà il link via email.', 'hello-elementor-child'); ?></span>
        <button type="button" class="invite-secondary" data-invite-close><?php echo esc_html__('Annulla', 'hello-elementor-child'); ?></button>
        <button type="submit" class="invite-primary" form="gameInviteForm" data-invite-submit disabled><?php echo esc_html__('Invia invito', 'hello-elementor-child'); ?></button>
    </footer>
</section>

<?php if ($can_manage_scrivania): ?>
<section id="scrivaniaInviteModal" class="dashboard-modal" role="dialog" aria-modal="true" aria-labelledby="scrivaniaInviteModalTitle" data-invite-kind="scrivania" hidden>
    <header class="invite-header">
        <div><p class="invite-eyebrow"><?php echo esc_html__('Tool carte', 'hello-elementor-child'); ?></p><h2 id="scrivaniaInviteModalTitle" tabindex="-1"><?php echo esc_html__('Invita alla Scrivania', 'hello-elementor-child'); ?></h2>
        <p class="invite-subtitle"><?php echo esc_html__('Scegli chi partecipa e prepara la sessione.', 'hello-elementor-child'); ?></p></div>
        <button type="button" class="invite-close" data-invite-close aria-label="<?php echo esc_attr__('Chiudi la finestra', 'hello-elementor-child'); ?>">×</button>
    </header>
    <div class="invite-body">
        <form id="scrivaniaInviteForm" class="invite-form invite-form--columns" novalidate>
            <div class="invite-contacts">
                <div class="invite-section-heading"><label for="scrivaniaInviteModalSearch"><?php echo esc_html__('Partecipanti', 'hello-elementor-child'); ?></label><span class="invite-count" aria-live="polite"><?php echo esc_html__('0 selezionati', 'hello-elementor-child'); ?></span></div>
                <p class="invite-hint"><?php echo esc_html__('Seleziona fino a 8 invitati. Tu non sei incluso nel conteggio.', 'hello-elementor-child'); ?></p>
                <p class="invite-hint" data-invite-limit-status role="status"></p>
                <input id="scrivaniaInviteModalSearch" class="invite-search" type="search" placeholder="<?php echo esc_attr__('Cerca nome o email', 'hello-elementor-child'); ?>" autocomplete="off" aria-controls="scrivaniaContattiList">
                <div id="scrivaniaContattiList" class="invite-contact-list" role="group" aria-label="<?php echo esc_attr__('Contatti da invitare', 'hello-elementor-child'); ?>" aria-describedby="scrivaniaInviteModalContactsError"><p><?php echo esc_html__('Caricamento contatti…', 'hello-elementor-child'); ?></p></div>
                <p class="invite-no-results" hidden><?php echo esc_html__('Nessun contatto corrisponde alla ricerca.', 'hello-elementor-child'); ?></p>
                <p id="scrivaniaInviteModalContactsError" class="invite-field-error"></p>
            </div>
            <div class="invite-settings">
                <div class="scrivania-deck-picker">
                    <label class="dashboard-modal-label" for="scrivania_mazzo"><?php echo esc_html__('Scegli il mazzo', 'hello-elementor-child'); ?></label>
                    <select
                        id="scrivania_mazzo"
                        class="dashboard-modal-field scrivania-deck-select"
                        aria-describedby="scrivaniaDeckPreview"
                    >
                        <?php foreach ($scrivania_deck_options as $deck_option) : ?>
                            <option
                                value="<?php echo esc_attr($deck_option['id']); ?>"
                                data-label="<?php echo esc_attr($deck_option['label']); ?>"
                                data-description="<?php echo esc_attr($deck_option['description'] ?? ''); ?>"
                                data-preview-url="<?php echo esc_url($deck_option['preview_url'] ?? ''); ?>"
                            ><?php echo esc_html($deck_option['label']); ?></option>
                        <?php endforeach; ?>
                    </select>

                    <div id="scrivaniaDeckPreview" class="scrivania-deck-preview" aria-live="polite">
                        <img
                            id="scrivaniaDeckPreviewImage"
                            class="scrivania-deck-preview-image"
                            src="<?php echo esc_url($scrivania_initial_deck['preview_url'] ?? ''); ?>"
                            alt="<?php echo esc_attr(!empty($scrivania_initial_deck['label']) ? __('Anteprima ', 'hello-elementor-child') . $scrivania_initial_deck['label'] : ''); ?>"
                            <?php echo empty($scrivania_initial_deck['preview_url']) ? 'hidden' : ''; ?>
                        >
                        <div class="scrivania-deck-preview-copy">
                            <strong id="scrivaniaDeckPreviewLabel"><?php echo esc_html($scrivania_initial_deck['label'] ?? ''); ?></strong>
                            <span id="scrivaniaDeckPreviewDescription"><?php echo esc_html($scrivania_initial_deck['description'] ?? ''); ?></span>
                        </div>
                    </div>
                </div>
                <div class="invite-schedule">
                    <div>
                        <label for="data_scrivania"><?php echo esc_html__('Data', 'hello-elementor-child'); ?></label>
                        <input type="date" id="data_scrivania" required aria-describedby="data_scrivania_error">
                        <span class="invite-field-error" id="data_scrivania_error"></span>
                    </div>
                    <div>
                        <label for="ora_scrivania"><?php echo esc_html__('Ora', 'hello-elementor-child'); ?></label>
                        <input type="time" id="ora_scrivania" required aria-describedby="ora_scrivania_error">
                        <span class="invite-field-error" id="ora_scrivania_error"></span>
                    </div>
                </div>
            </div>
        </form>
        <div class="invite-error" role="alert" hidden></div>
        <div class="invite-result" hidden></div>
    </div>
    <footer class="invite-footer">
        <span class="invite-footer-note"><?php echo esc_html__('Gli invitati riceveranno un link personale.', 'hello-elementor-child'); ?></span>
        <button type="button" class="invite-secondary" data-invite-close><?php echo esc_html__('Annulla', 'hello-elementor-child'); ?></button>
        <button type="submit" class="invite-primary" form="scrivaniaInviteForm" data-invite-submit disabled><?php echo esc_html__('Invia invito', 'hello-elementor-child'); ?></button>
    </footer>
</section>
<?php endif; ?>
<div id="modalBackdrop" class="dashboard-modal-backdrop" hidden></div>


<script type="text/javascript">
    var ajaxurl = "<?php echo admin_url('admin-ajax.php'); ?>";
    var scrivaniaDashboardInvitesNonce = "<?php echo esc_js(wp_create_nonce('scrivania_dashboard_invites')); ?>";
    var scrivaniaCreateSessionNonce = "<?php echo esc_js(wp_create_nonce('scrivania_create_session')); ?>";
    var rubricaContattiNonce = "<?php echo esc_js(wp_create_nonce('rubrica_contatti')); ?>";
    var gameInviteNonce = "<?php echo esc_js(wp_create_nonce('ipt_game_invite')); ?>";
</script>

<script>
function iptT(message, values = {}) {
    const translated = window.iptI18n?.["hello-elementor-child"]?.[message] ?? message;
    return translated.replace(/\{(\w+)\}/g, (match, key) => Object.prototype.hasOwnProperty.call(values, key) ? String(values[key]) : match);
}
function iptEscape(value) { return String(value).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c])); }

    function toggleTab(id, sessionId) {
        const tabs = document.querySelectorAll('.pmpro-tab-content');
        const buttons = document.querySelectorAll('.pmpro-membership-tabs [data-tab-target]');

        tabs.forEach(tab => {
            const isActive = tab.id === id;
            tab.hidden = !isActive;
            tab.setAttribute('aria-hidden', isActive ? 'false' : 'true');
        });

        buttons.forEach(button => {
            const isActive = button.getAttribute('data-tab-target') === id;
            button.classList.toggle('active', isActive);
            button.setAttribute('aria-selected', isActive ? 'true' : 'false');
        });

        if (id === 'gestione-inviti' && typeof window.scrivaniaDashboardLoadInvites === 'function') {
            window.scrivaniaDashboardLoadInvites(sessionId);
        }

        if (id === 'rubrica-contatti' && typeof window.dashboardCaricaRubrica === 'function') {
            window.dashboardCaricaRubrica();
        }
    }
    jQuery(document).ready(function($) {
        function escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/\"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function setScrivaniaInvitesMsg(html, type) {
            const allowedTypes = ['error', 'success', 'info'];
            const messageType = allowedTypes.includes(type) ? type : 'info';
            $('#scrivaniaInvitesMsg').html('<div class="dashboard-feedback dashboard-feedback--' + messageType + '">' + html + '</div>');
        }

        function caricaRubrica() {
            $.post(ajaxurl, {
                action: 'carica_contatti_utente'
            }, function(data) {
                $('#rubricaContatti').html(data);
            }).fail(function() {
                $('#rubricaContatti').html(("<div class=\"dashboard-feedback dashboard-feedback--error\">" + iptEscape(iptT("Errore nel caricamento contatti. Riprova.")) + "</div>"));
            });
        }

        // Espone la funzione per usarla da toggleTab()
        window.dashboardCaricaRubrica = caricaRubrica;

        function getRubricaFeedbackStatus(html) {
            return $('<div>').html(String(html ?? '')).find('.rubrica-feedback').first().data('status') || '';
        }

        $('#aggiungiContattoForm').on('submit', function(e) {
            e.preventDefault();

            const $form = $(this);
            const $submit = $form.find('button[type="submit"]');
            const nome = $.trim($('#contatto_nome').val());
            const email = $.trim($('#contatto_email').val());

            if (!nome || !email) {
                $('#rubrica_msg').html(("<div class=\"rubrica-feedback dashboard-feedback dashboard-feedback--error\" data-status=\"error\">" + iptEscape(iptT("Compila nome ed email.")) + "</div>"));
                return;
            }

            $submit.prop('disabled', true);
            $('#rubrica_msg').html(("<div class=\"rubrica-feedback dashboard-feedback dashboard-feedback--info\" data-status=\"info\">" + iptEscape(iptT("Salvataggio in corso...")) + "</div>"));

            $.post(ajaxurl, {
                action: 'aggiungi_contatto_utente',
                nonce: rubricaContattiNonce,
                nome: nome,
                email: email
            }, function(response) {
                const feedbackHtml = String(response ?? '');

                $('#rubrica_msg').html(feedbackHtml);

                if (getRubricaFeedbackStatus(feedbackHtml) === 'success') {
                    if ($form.length && $form[0]) {
                        $form[0].reset();
                    }
                    caricaRubrica();
                }
            }).fail(function() {
                $('#rubrica_msg').html(("<div class=\"rubrica-feedback dashboard-feedback dashboard-feedback--error\" data-status=\"error\">" + iptEscape(iptT("Errore di rete durante il salvataggio. Riprova.")) + "</div>"));
            }).always(function() {
                $submit.prop('disabled', false);
            });
        });

        $('#rubricaContatti').on('click', '.rubrica-delete-btn', function() {
            const $button = $(this);
            const email = String($button.data('contact-email') || '');
            const name = String($button.data('contact-name') || '').trim();
            const label = name ? (name + ' <' + email + '>') : email;

            if (!email) {
                $('#rubrica_msg').html(("<div class=\"rubrica-feedback dashboard-feedback dashboard-feedback--error\" data-status=\"error\">" + iptEscape(iptT("Contatto non valido.")) + "</div>"));
                return;
            }

            if (!window.confirm(iptT('Vuoi eliminare il contatto {name} dalla rubrica?', { name: label }))) {
                return;
            }

            $button.prop('disabled', true);
            $('#rubrica_msg').html(("<div class=\"rubrica-feedback dashboard-feedback dashboard-feedback--info\" data-status=\"info\">" + iptEscape(iptT("Eliminazione in corso...")) + "</div>"));

            $.post(ajaxurl, {
                action: 'elimina_contatto_utente',
                nonce: rubricaContattiNonce,
                email: email
            }, function(response) {
                const feedbackHtml = String(response ?? '');

                $('#rubrica_msg').html(feedbackHtml);

                if (getRubricaFeedbackStatus(feedbackHtml) === 'success') {
                    caricaRubrica();
                }
            }).fail(function() {
                $('#rubrica_msg').html(("<div class=\"rubrica-feedback dashboard-feedback dashboard-feedback--error\" data-status=\"error\">" + iptEscape(iptT("Errore di rete durante l'eliminazione. Riprova.")) + "</div>"));
            }).always(function() {
                $button.prop('disabled', false);
            });
        });

        function renderScrivaniaSessions(sessions, selectedSessionId) {
            const $sel = $('#scrivaniaSessionSelect');
            const current = String(selectedSessionId ?? '');

            $sel.empty();
            if (!sessions || sessions.length === 0) {
                $sel.append(("<option value=\"\">" + iptEscape(iptT("Nessuna sessione")) + "</option>"));
                return;
            }

            sessions.forEach(s => {
                const id = String(s.id);
                const archived = s.archived ? ' (archiviata)' : '';
                const name = s.name ? s.name : (iptT("Sessione ") + id);
                const created = s.created_at ? (' - ' + String(s.created_at).slice(0, 10)) : '';
                const label = escapeHtml(name + ' #' + id + archived + created);
                const selectedAttr = (id === current) ? ' selected' : '';
                $sel.append('<option value="' + escapeHtml(id) + '"' + selectedAttr + '>' + label + '</option>');
            });
        }

        function renderScrivaniaInvites(invites, features) {
            if (!invites || invites.length === 0) {
                $('#scrivaniaInvitesTableWrap').html(("<p>" + iptEscape(iptT("Nessun invito trovato per questa sessione.")) + "</p>"));
                return;
            }

            const canRole = !!(features && features.role);
            let html = '';
            html += '<table class="scrivania-invites-table">';
            html += '<thead><tr>';
            html += ("<th>" + iptEscape(iptT("Email")) + "</th>");
            html += ("<th>" + iptEscape(iptT("Ruolo")) + "</th>");
            html += ("<th>" + iptEscape(iptT("Stato")) + "</th>");
            html += ("<th>" + iptEscape(iptT("Invito")) + "</th>");
            html += ("<th>" + iptEscape(iptT("Azioni")) + "</th>");
            html += '</tr></thead>';
            html += '<tbody>';

            invites.forEach(inv => {
                const id = inv.id;
                const email = escapeHtml(inv.email || '');
                const role = String(inv.role || 'viewer');
                const status = String(inv.status || 'pending');

                const statusLabels = {
                    pending: iptT('In attesa'), verified: iptT('Verificato'),
                    consumed: iptT('Accettato'), revoked: iptT('Revocato')
                };
                const statusLabel = escapeHtml(statusLabels[status] || status);
                const statusPill = '<span class="scrivania-invites-status">' + statusLabel + '</span>';

                const whenParts = [];
                if (inv.data_invito) whenParts.push(escapeHtml(inv.data_invito));
                if (inv.ora_invito) whenParts.push(escapeHtml(inv.ora_invito));
                const whenStr = whenParts.length ? whenParts.join(' ') : '-';

                let meta = '';
                if (inv.invitato_name) {
                    meta += '<div><strong>' + escapeHtml(inv.invitato_name) + '</strong></div>';
                }
                if (inv.invitato_user_id) {
                    meta += ("<div class=\"scrivania-invite-meta\">" + iptEscape(iptT("User ID: "))) + escapeHtml(inv.invitato_user_id) + '</div>';
                }
                if (inv.last_sent_at) {
                    meta += ("<div class=\"scrivania-invite-meta\">" + iptEscape(iptT("Ultimo invio: "))) + escapeHtml(inv.last_sent_at) + '</div>';
                } else if (inv.created_at) {
                    meta += ("<div class=\"scrivania-invite-meta\">" + iptEscape(iptT("Creato: "))) + escapeHtml(inv.created_at) + '</div>';
                }
                if (inv.resend_count !== null && inv.resend_count !== undefined) {
                    meta += ("<div class=\"scrivania-invite-meta\">" + iptEscape(iptT("Reinvii: "))) + escapeHtml(inv.resend_count) + '</div>';
                }

                let roleCell = '-';
                if (canRole) {
                    const viewerSel = role === 'viewer' ? ' selected' : '';
                    const editorSel = role === 'editor' ? ' selected' : '';
                    roleCell = '' +
                        '<select class="scrivaniaRoleSelect" data-invite-id="' + escapeHtml(id) + '">' +
                        '<option value="viewer"' + viewerSel + (">" + iptEscape(iptT("Osservatore")) + "</option>") +
                        '<option value="editor"' + editorSel + (">" + iptEscape(iptT("Editor")) + "</option>") +
                        '</select>';
                }

                const resendLabel = (status === 'revoked') ? iptT("Reinvita") : iptT("Reinvia");
                const revokeDisabled = (status === 'revoked') ? ' disabled' : '';

                html += '<tr>';
                html += '<td>' + email + '</td>';
                html += '<td>' + roleCell + '</td>';
                html += '<td>' + statusPill + '</td>';
                html += '<td>';
                html += ("<div><strong>" + iptEscape(iptT("Quando:")) + "</strong> ") + whenStr + '</div>';
                html += meta;
                html += '</td>';
                html += '<td>';
                html += '<div class="scrivania-invites-actions">';
                html += '<button type="button" class="scrivaniaResendBtn" data-invite-id="' + escapeHtml(id) + '">' + resendLabel + '</button>';
                html += '<button type="button" class="scrivaniaRevokeBtn" data-invite-id="' + escapeHtml(id) + '"' + revokeDisabled + (">" + iptEscape(iptT("Revoca")) + "</button>");
                html += '</div>';
                html += '</td>';
                html += '</tr>';
            });

            html += '</tbody></table>';
            $('#scrivaniaInvitesTableWrap').html(html);
        }

        function updateScrivaniaToolLink(sessions, selectedSessionId) {
            const $link = $('#scrivaniaOpenToolLink');
            let url = null;
            if (sessions && sessions.length) {
                const sid = String(selectedSessionId);
                const found = sessions.find(s => String(s.id) === sid);
                if (found && found.tool_link) {
                    url = found.tool_link;
                }
            }

            if (url) {
                $link.attr('href', url).prop('hidden', false);
            } else {
                $link.attr('href', '#').prop('hidden', true);
            }
        }

        function loadScrivaniaInvites(sessionId) {
            if (!document.getElementById('scrivaniaInvitesTableWrap')) return;
            setScrivaniaInvitesMsg('', '');
            $('#scrivaniaInvitesTableWrap').html(("<p>" + iptEscape(iptT("Caricamento inviti...")) + "</p>"));

            $.post(ajaxurl, {
                action: 'scrivania_dashboard_get_invites',
                nonce: scrivaniaDashboardInvitesNonce,
                session_id: sessionId || ''
            }, function(resp) {
                if (!resp || !resp.success) {
                    const msg = resp && resp.data && resp.data.message ? resp.data.message : iptT("Errore nel caricamento inviti.");
                    setScrivaniaInvitesMsg(escapeHtml(msg), 'error');
                    $('#scrivaniaInvitesTableWrap').html(("<p>" + iptEscape(iptT("Impossibile caricare.")) + "</p>"));
                    return;
                }

                const data = resp.data || {};
                renderScrivaniaSessions(data.sessions || [], data.selected_session_id || 0);
                updateScrivaniaToolLink(data.sessions || [], data.selected_session_id || 0);
                renderScrivaniaInvites(data.invites || [], data.features || {});
            }, 'json').fail(function() {
                setScrivaniaInvitesMsg(iptT("Errore di rete durante il caricamento."), 'error');
                $('#scrivaniaInvitesTableWrap').html(("<p>" + iptEscape(iptT("Impossibile caricare.")) + "</p>"));
            });
        }

        // Expose per toggleTab()
        window.scrivaniaDashboardLoadInvites = loadScrivaniaInvites;

        $('#scrivaniaInvitesRefresh').on('click', function() {
            loadScrivaniaInvites($('#scrivaniaSessionSelect').val());
        });

        $('#scrivaniaSessionSelect').on('change', function() {
            loadScrivaniaInvites($(this).val());
        });

        $('#scrivaniaInvitesTableWrap').on('change', '.scrivaniaRoleSelect', function() {
            const inviteId = $(this).data('invite-id');
            const role = $(this).val();
            setScrivaniaInvitesMsg(iptT("Salvataggio ruolo..."), '');

            $.post(ajaxurl, {
                action: 'scrivania_dashboard_update_invite_role',
                nonce: scrivaniaDashboardInvitesNonce,
                invite_id: inviteId,
                role: role
            }, function(resp) {
                if (!resp || !resp.success) {
                    const msg = resp && resp.data && resp.data.message ? resp.data.message : iptT("Errore nel salvataggio del ruolo.");
                    setScrivaniaInvitesMsg(escapeHtml(msg), 'error');
                    return;
                }
                setScrivaniaInvitesMsg(iptT("Ruolo aggiornato."), 'success');
            }, 'json').fail(function() {
                setScrivaniaInvitesMsg(iptT("Errore di rete durante il salvataggio."), 'error');
            });
        });

        $('#scrivaniaInvitesTableWrap').on('click', '.scrivaniaRevokeBtn', function() {
            const inviteId = $(this).data('invite-id');
            if (!inviteId) return;
            if (!confirm(iptT("Vuoi revocare questo invito?"))) return;

            setScrivaniaInvitesMsg(iptT("Revoca in corso..."), '');
            $.post(ajaxurl, {
                action: 'scrivania_dashboard_revoke_invite',
                nonce: scrivaniaDashboardInvitesNonce,
                invite_id: inviteId
            }, function(resp) {
                if (!resp || !resp.success) {
                    const msg = resp && resp.data && resp.data.message ? resp.data.message : iptT("Errore durante la revoca.");
                    setScrivaniaInvitesMsg(escapeHtml(msg), 'error');
                    return;
                }
                setScrivaniaInvitesMsg(iptT("Invito revocato."), 'success');
                loadScrivaniaInvites($('#scrivaniaSessionSelect').val());
            }, 'json').fail(function() {
                setScrivaniaInvitesMsg(iptT("Errore di rete durante la revoca."), 'error');
            });
        });

        $('#scrivaniaInvitesTableWrap').on('click', '.scrivaniaResendBtn', function() {
            const inviteId = $(this).data('invite-id');
            if (!inviteId) return;

            setScrivaniaInvitesMsg(iptT("Invio email in corso..."), '');
            $.post(ajaxurl, {
                action: 'scrivania_dashboard_resend_invite',
                nonce: scrivaniaDashboardInvitesNonce,
                invite_id: inviteId
            }, function(resp) {
                if (!resp || !resp.success) {
                    const msg = resp && resp.data && resp.data.message ? resp.data.message : iptT("Errore durante l'invio.");
                    setScrivaniaInvitesMsg(escapeHtml(msg), 'error');
                    return;
                }
                setScrivaniaInvitesMsg(iptT("Email inviata."), 'success');
                loadScrivaniaInvites($('#scrivaniaSessionSelect').val());
            }, 'json').fail(function() {
                setScrivaniaInvitesMsg(iptT("Errore di rete durante l'invio."), 'error');
            });
        });




    });
</script>

<?php get_footer(); ?>
