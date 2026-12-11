<?php
/**
 * Plugin Name: PDF Editor Online
 * Description: Browser-based PDF editor with text, image, page and merge tools.
 * Version: 1.0.1
 * Author: UAServer
 * Text Domain: pdfeditor-online
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */
if (!defined('ABSPATH')) { exit; }

define('PDFEO_VERSION', '1.0.1');
define('PDFEO_FILE', __FILE__);
define('PDFEO_DIR', plugin_dir_path(__FILE__));
define('PDFEO_URL', plugin_dir_url(__FILE__));

final class PDFEO_Plugin {
    private static $instance = null;
    public static function instance() {
        if (null === self::$instance) { self::$instance = new self(); }
        return self::$instance;
    }
    private function __construct() {
        add_action('init', array($this, 'shortcodes'));
        add_action('wp_enqueue_scripts', array($this, 'register_assets'));
        add_action('admin_menu', array($this, 'admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_filter('pre_set_site_transient_update_plugins', array($this, 'check_update'));
        add_filter('plugins_api', array($this, 'plugin_info'), 20, 3);
    }
    public function register_assets() {
        wp_register_style('pdfeo-editor', PDFEO_URL . 'assets/editor.css', array(), PDFEO_VERSION);
        wp_register_script('pdfeo-pdfjs', 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js', array(), '3.11.174', true);
        wp_register_script('pdfeo-pdflib', 'https://cdn.jsdelivr.net/npm/pdf-lib@1.17.1/dist/pdf-lib.min.js', array(), '1.17.1', true);
        wp_register_script('pdfeo-editor', PDFEO_URL . 'assets/editor.js', array('pdfeo-pdfjs', 'pdfeo-pdflib'), PDFEO_VERSION, true);
    }
    public function shortcodes() {
        add_shortcode('pdf_editor_online', array($this, 'render_editor'));
    }
    public function render_editor($atts = array()) {
        wp_enqueue_style('pdfeo-editor');
        wp_enqueue_script('pdfeo-pdfjs');
        wp_enqueue_script('pdfeo-pdflib');
        wp_enqueue_script('pdfeo-editor');
        $locale = function_exists('determine_locale') ? determine_locale() : get_locale();
        $is_uk = (0 === strpos(strtolower($locale), 'uk'));
        $tr = function($en, $uk) use ($is_uk) { return $is_uk ? $uk : $en; };
        $config = array(
            'version' => PDFEO_VERSION,
            'adApiBase' => untrailingslashit(esc_url_raw(get_option('pdfeo_ad_api_base', home_url()))),
            'strings' => array(
                'open' => $tr('Open PDF', 'Відкрити PDF'),
                'download' => $tr('Download PDF', 'Завантажити PDF'),
                'addText' => $tr('Add text', 'Додати текст'),
                'addImage' => $tr('Add image', 'Додати зображення'),
                'whiteout' => $tr('Cover area', 'Закрити ділянку'),
                'deletePage' => $tr('Delete page', 'Видалити сторінку'),
                'rotate' => $tr('Rotate', 'Повернути'),
                'merge' => $tr('Merge PDF', 'Об’єднати PDF'),
                'previous' => $tr('Previous', 'Назад'),
                'next' => $tr('Next', 'Далі'),
                'zoomIn' => $tr('Zoom in', 'Збільшити'),
                'zoomOut' => $tr('Zoom out', 'Зменшити'),
                'empty' => $tr('Open a PDF file to start editing.', 'Відкрийте PDF-файл, щоб почати редагування.'),
                'working' => $tr('Processing…', 'Обробка…'),
                'error' => $tr('Could not process this PDF file.', 'Не вдалося обробити PDF-файл.'),
                'textPrompt' => $tr('Enter text to add:', 'Введіть текст:'),
                'saved' => $tr('Your PDF is ready.', 'Ваш PDF готовий.'),
            ),
        );
        wp_add_inline_script('pdfeo-editor', 'window.PDFEO_CONFIG = ' . wp_json_encode($config) . ';', 'before');
        $ad_slug = sanitize_title(get_option('pdfeo_ad_project_slug', ''));
        ob_start(); ?>
        <div class="pdfeo-shell" data-pdfeo>
            <header class="pdfeo-header">
                <div class="pdfeo-brand"><span class="pdfeo-mark">PDF</span><span>Editor</span><small>ONLINE</small></div>
                <div class="pdfeo-actions">
                    <label class="pdfeo-button pdfeo-primary"><?php echo esc_html($tr('Open PDF', 'Відкрити PDF')); ?><input type="file" accept="application/pdf,.pdf" data-open hidden></label>
                    <label class="pdfeo-button"><?php echo esc_html($tr('Merge PDF', 'Об’єднати PDF')); ?><input type="file" accept="application/pdf,.pdf" data-merge hidden></label>
                    <button class="pdfeo-button pdfeo-download" type="button" data-download disabled><?php echo esc_html($tr('Download PDF', 'Завантажити PDF')); ?></button>
                </div>
            </header>
            <nav class="pdfeo-toolbar" aria-label="<?php echo esc_attr($tr('PDF tools', 'Інструменти PDF')); ?>">
                <button type="button" class="pdfeo-tool is-active" data-tool="select"><?php echo esc_html($tr('Select', 'Вибір')); ?></button>
                <button type="button" class="pdfeo-tool" data-tool="text"><?php echo esc_html($tr('Add text', 'Додати текст')); ?></button>
                <label class="pdfeo-tool"><?php echo esc_html($tr('Add image', 'Додати зображення')); ?><input type="file" accept="image/png,image/jpeg" data-image hidden></label>
                <button type="button" class="pdfeo-tool" data-tool="whiteout"><?php echo esc_html($tr('Cover area', 'Закрити ділянку')); ?></button>
                <button type="button" class="pdfeo-tool" data-rotate><?php echo esc_html($tr('Rotate', 'Повернути')); ?></button>
                <button type="button" class="pdfeo-tool pdfeo-danger" data-delete><?php echo esc_html($tr('Delete page', 'Видалити сторінку')); ?></button>
                <span class="pdfeo-status" data-status><?php echo esc_html($tr('Open a PDF file to start editing.', 'Відкрийте PDF-файл, щоб почати редагування.')); ?></span>
            </nav>
            <main class="pdfeo-workspace">
                <aside class="pdfeo-pages"><div class="pdfeo-pages-title"><?php echo esc_html($tr('Pages', 'Сторінки')); ?></div><div data-thumbnails></div></aside>
                <section class="pdfeo-stage">
                    <div class="pdfeo-stagebar">
                        <button type="button" data-prev disabled>‹</button><span data-page>0 / 0</span><button type="button" data-next disabled>›</button>
                        <span class="pdfeo-stage-spacer"></span>
                        <button type="button" data-zoom-out>−</button><span data-zoom>100%</span><button type="button" data-zoom-in>+</button>
                    </div>
                    <div class="pdfeo-canvas-scroll"><div class="pdfeo-page-wrap" data-page-wrap><div class="pdfeo-empty"><?php echo esc_html($tr('Open a PDF file to start editing.', 'Відкрийте PDF-файл, щоб почати редагування.')); ?></div></div></div>
                </section>
            </main>
            <?php if ($ad_slug) : ?>
                <div class="pdfeo-ad" data-ad-project="<?php echo esc_attr($ad_slug); ?>" aria-label="<?php echo esc_attr($tr('Advertisement', 'Реклама')); ?>"></div>
            <?php endif; ?>
            <footer class="pdfeo-footer">PDF Editor Online · UAServer</footer>
        </div>
        <?php
        return ob_get_clean();
    }
    public function admin_menu() {
        add_options_page(__('PDF Editor Online', 'pdfeditor-online'), __('PDF Editor Online', 'pdfeditor-online'), 'manage_options', 'pdfeo-settings', array($this, 'settings_page'));
    }
    public function register_settings() {
        register_setting('pdfeo_settings', 'pdfeo_ad_project_slug', array('sanitize_callback' => 'sanitize_title'));
        register_setting('pdfeo_settings', 'pdfeo_ad_api_base', array('sanitize_callback' => 'esc_url_raw'));
    }
    public function settings_page() { ?>
        <div class="wrap"><h1>PDF Editor Online</h1>
            <form method="post" action="options.php">
                <?php settings_fields('pdfeo_settings'); ?>
                <table class="form-table"><tr><th scope="row"><label for="pdfeo_ad_project_slug"><?php esc_html_e('UA Project Manager project slug (optional)', 'pdfeditor-online'); ?></label></th>
                <td><input class="regular-text" id="pdfeo_ad_project_slug" name="pdfeo_ad_project_slug" value="<?php echo esc_attr(get_option('pdfeo_ad_project_slug', '')); ?>">
                <p class="description"><?php esc_html_e('If set, the editor requests an active ad from the UA Project Manager REST API.', 'pdfeditor-online'); ?></p></td></tr>
                <tr><th scope="row"><label for="pdfeo_ad_api_base"><?php esc_html_e('Advertising API base URL', 'pdfeditor-online'); ?></label></th>
                <td><input class="regular-text" id="pdfeo_ad_api_base" name="pdfeo_ad_api_base" value="<?php echo esc_attr(get_option('pdfeo_ad_api_base', home_url())); ?>"></td></tr></table>
                <?php submit_button(); ?>
            </form>
        </div><?php
    }
    private function latest_release() {
        $cached = get_transient('pdfeo_latest_release');
        if (false !== $cached) { return $cached; }
        $response = wp_remote_get('https://api.github.com/repos/portallcomua/PDFEditor-online/releases/latest', array(
            'timeout' => 8,
            'headers' => array('Accept' => 'application/vnd.github+json', 'User-Agent' => 'PDFEditor-Online-WordPress'),
        ));
        if (is_wp_error($response) || 200 !== wp_remote_retrieve_response_code($response)) { return false; }
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($data) || empty($data['tag_name'])) { return false; }
        set_transient('pdfeo_latest_release', $data, 15 * MINUTE_IN_SECONDS);
        return $data;
    }
    public function check_update($transient) {
        if (!is_object($transient) || empty($transient->checked)) { return $transient; }
        $release = $this->latest_release();
        if (!$release) { return $transient; }
        $version = ltrim($release['tag_name'], 'v');
        if (version_compare($version, PDFEO_VERSION, '>')) {
            $plugin = plugin_basename(PDFEO_FILE);
            $package = '';
            if (!empty($release['assets']) && is_array($release['assets'])) {
                foreach ($release['assets'] as $asset) {
                    if (!empty($asset['name']) && 'pdfeditor-online.zip' === $asset['name'] && !empty($asset['browser_download_url'])) {
                        $package = $asset['browser_download_url'];
                        break;
                    }
                }
            }
            if ($package) {
                $transient->response[$plugin] = (object) array(
                    'slug' => 'pdfeditor-online',
                    'plugin' => $plugin,
                    'new_version' => $version,
                    'url' => 'https://github.com/portallcomua/PDFEditor-online',
                    'package' => $package,
                );
            }
        }
        return $transient;
    }
    public function plugin_info($result, $action, $args) {
        if ('plugin_information' !== $action || empty($args->slug) || 'pdfeditor-online' !== $args->slug) { return $result; }
        $release = $this->latest_release();
        if (!$release) { return $result; }
        return (object) array(
            'name' => 'PDF Editor Online',
            'slug' => 'pdfeditor-online',
            'version' => ltrim($release['tag_name'], 'v'),
            'author' => '<a href="https://uaserver.pp.ua">UAServer</a>',
            'homepage' => 'https://github.com/portallcomua/PDFEditor-online',
            'download_link' => !empty($release['assets'][0]['browser_download_url']) ? $release['assets'][0]['browser_download_url'] : $release['zipball_url'],
            'sections' => array('description' => 'Browser-based PDF editor for WordPress.'),
        );
    }
}
PDFEO_Plugin::instance();
