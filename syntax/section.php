<?php
/** @license GPL-2.0-only */
if (!defined('DOKU_INC')) die();

class syntax_plugin_foldedsection_section extends DokuWiki_Syntax_Plugin
{
    public function getType() { return 'container'; }
    public function getPType() { return 'stack'; }
    public function getSort() { return 390; }
    public function getAllowedTypes()
    {
        return ['container', 'substition', 'protected', 'disabled', 'paragraphs', 'formatting'];
    }

    public function connectTo($mode)
    {
        // Also connect inside paragraph-bearing plugin containers (e.g. Wrap's
        // <div indent> and <WRAP>). Inline/protected modes cannot contain our div.
        if ($mode !== 'base') {
            if (strpos($mode, 'plugin_') !== 0 || $mode === 'plugin_foldedsection_section') return;
            $parent = plugin_load('syntax', substr($mode, 7));
            if (!$parent || $parent->getPType() !== 'stack') return;
        }
        // Keep the line break available to line-oriented body syntax.
        $this->Lexer->addEntryPattern(
            '\+\+==[^\n|]+\|[ \t]*(?=\n)(?=[\s\S]*?\n[ \t]*\+\+==[ \t]*(?=\n|$))',
            $mode,
            'plugin_foldedsection_section'
        );
    }

    public function postConnect()
    {
        // Some block modes consume their trailing newline before returning here.
        $this->Lexer->addExitPattern('(?:\n|(?<=\n)|^)[ \t]*\+\+==[ \t]*(?=\n|$)', 'plugin_foldedsection_section');
        // Use local heading boundaries instead of core header mode, which closes
        // the page's outer section. Leave the heading's byte position intact.
        $this->Lexer->addPattern('(?<=\n)[ \t]*={2,}[^\n]+={2,}[ \t]*(?=\n)', 'plugin_foldedsection_section');
    }

    public function handle($match, $state, $pos, Doku_Handler $handler)
    {
        global $conf;
        if ($state === DOKU_LEXER_ENTER) {
            $handler->setStatus('foldedsection_heading', false);
            $handler->setStatus('foldedsection_edit', false);
            $label = trim(substr($match, 4, strpos($match, '|') - 4));
            if ($label === '') $label = 'More details';
            // The inline label precedes the stack instruction. DokuWiki then closes
            // the introductory paragraph before opening the block, keeping valid HTML.
            $handler->addCall('plugin', ['foldedsection_label', [$label], DOKU_LEXER_SPECIAL, $match], $pos);
        } elseif ($state === DOKU_LEXER_MATCHED) {
            $title = trim($match);
            $level = max(1, 7 - strspn($title, '='));
            $title = trim(trim($title, '='));
            if ($title === '') return false;
            if ($handler->getStatus('foldedsection_heading')) {
                $handler->addCall('section_close', [], $pos);
            }
            // Native header instructions preserve anchors, TOC/metadata entries,
            // and edit offsets, without changing the handler's outer section flag.
            $handler->addCall('header', [$title, $level, $pos], $pos);
            $handler->addCall('section_open', [$level], $pos);
            $handler->setStatus('foldedsection_heading', true);
            if ($level <= $conf['maxseclevel']) $handler->setStatus('foldedsection_edit', true);
            return false;
        } elseif ($state === DOKU_LEXER_UNMATCHED) {
            $handler->addCall('cdata', [$match], $pos);
            return false;
        } elseif ($state === DOKU_LEXER_EXIT) {
            if ($handler->getStatus('foldedsection_heading')) {
                $handler->addCall('section_close', [], $pos);
            }
            return [$state, $pos, $handler->getStatus('foldedsection_edit')];
        }
        return [$state];
    }

    public function render($mode, Doku_Renderer $renderer, $data)
    {
        if ($mode !== 'xhtml') return false;
        if ($data[0] === DOKU_LEXER_ENTER) {
            $helper = plugin_load('helper', 'foldedsection');
            // Protect the surrounding heading's edit range from inner headers.
            // The unnamed boundary is discarded on exit and creates no button.
            $renderer->startSectionEdit(0, ['target' => 'plugin_foldedsection_boundary']);
            $renderer->doc .= '<div class="foldedsection-body" id="' . $helper->takeId($renderer) . '">';
        } elseif ($data[0] === DOKU_LEXER_EXIT) {
            if ($data[2]) $renderer->finishSectionEdit($data[1] - 1);
            $renderer->finishSectionEdit(0);
            $renderer->doc .= '</div>';
        }
        return true;
    }
}
