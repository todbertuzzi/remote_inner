<?php
namespace Elementor;

/** Public API doubles; real rendering in WordPress/Elementor still needs staging. */
class Plugin {
    public static $instance;
    public $preview;
    public $documents;
    public function __construct() {
        $this->preview = new class {
            public function is_preview_mode($id) {
                return !empty($GLOBALS['elementorPreview']) && (int) ($_GET['elementor-preview'] ?? 0) === $id;
            }
        };
        $this->documents = new class {
            public function get($id) {
                return new class {
                    public function is_built_with_elementor() { return !empty($GLOBALS['builderEnabled']); }
                    public function get_elements_data() { return $GLOBALS['builderElements'] ?? []; }
                };
            }
        };
    }
}
Plugin::$instance = new Plugin();
