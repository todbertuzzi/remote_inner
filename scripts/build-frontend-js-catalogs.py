from pathlib import Path
import json,re,os
# Regenerate literal PHP dictionaries before running build-frontend-catalogs.php.
repo = Path(__file__).resolve().parents[1]
os.chdir(repo)
root=repo.parent / 'scrivania-app'
def php(s):return "'"+s.replace('\\','\\\\').replace("'","\\'")+"'"
files={'hello-elementor-child':[Path('themes/hello-theme-child-master/dashboard-invites.js'),Path('themes/hello-theme-child-master/page-dashboard-utente.php'),Path('themes/hello-theme-child-master/single-gioco.php')], 'scrivania-collaborativa-api':list(root.glob('src/**/*.jsx'))+list(root.glob('src/hooks/*.js'))}
for d,paths in files.items():
 texts=set()
 for p in paths:
  for m in re.finditer(r'iptT\(("(?:[^"\\]|\\.)*"|\x27(?:[^\x27\\]|\\.)*\x27)',p.read_text()):
   lit=m[1]
   if lit[0]=='"':text=json.loads(lit)
   else:text=lit[1:-1].replace("\\'","'").replace('\\\\','\\')
   texts.add(text)
 folder=Path('themes/hello-theme-child-master') if d=='hello-elementor-child' else Path('plugins')/d
 (folder/'languages').mkdir(exist_ok=True)
 s="<?php\nif (!defined('ABSPATH')) exit;\n\n/** Frontend JS catalogue. Keep literal msgids so Loco Translate can extract them. */\nadd_action('wp_head', static function () {\n    $messages = array(\n"
 for t in sorted(texts):s+='        '+php(t)+' => __('+php(t)+', '+php(d)+'),\n'
 s+="    );\n    echo '<script id=\""+d+"-i18n\">window.iptI18n=window.iptI18n||{};window.iptI18n[\""+d+"\"]=' . wp_json_encode($messages, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>';\n}, 1);\n"
 (folder/'languages/frontend-js.php').write_text(s)
