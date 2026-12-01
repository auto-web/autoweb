<?php
require_once __DIR__ . '/Config.class.php';

class Faq {

    private static $faq_file = __DIR__ . '/../faq.ini';

    /**
     * Returns the questions of faq.ini, translated with gettext (i18n_init() must have been run), grouped by
     * section in the order of the file. The placeholders of the answers are replaced after the translation.
     *
     * @return array Sections: [['title' => string, 'items' => [['question' => string, 'answer' => string (HTML)],
     *               ...]], ...]; empty when faq.ini cannot be read
     */
    public static function sections() {
        // INI_SCANNER_NORMAL: quoted values on several lines (not allowed by INI_SCANNER_RAW)
        $questions = parse_ini_file(self::$faq_file, true, INI_SCANNER_NORMAL);
        if ($questions === false) {
            return [];
        }

        $port = (int) Config::getValue('sftp_port');
        $placeholders = [
            '%sftp_port%' => $port,
            '%ssh_command%' => 'ssh ' . ($port != 22 ? '-p ' . $port . ' ' : '') . 'login@autoweb.example.com',
        ];

        $sections = [];
        $title = null;
        foreach ($questions as $question) {
            if (!isset($question['section'], $question['question'], $question['answer'])) {
                continue;
            }
            $section_title = _($question['section']);
            if ($section_title !== $title) {
                $title = $section_title;
                $sections[] = ['title' => $title, 'items' => []];
            }
            $sections[count($sections) - 1]['items'][] = [
                'question' => _($question['question']),
                'answer' => strtr(_($question['answer']), $placeholders),
            ];
        }

        return $sections;
    }

}
