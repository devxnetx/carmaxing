<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Text for visitors belongs in lang/, or it stays in one language when they switch. */
class FixedTextTest extends TestCase
{
    /** Legal documents and mail to the accountant are always Bulgarian. */
    private const BULGARIAN_ONLY = [
        'invoices/document.blade.php',
        'emails/accounting-package.blade.php',
    ];

    /** The name of a language is written in that language. */
    private const ALLOWED_WORDS = ['Български'];

    public function test_views_and_scripts_have_no_fixed_cyrillic_text(): void
    {
        $found = [];

        foreach ([resource_path('views'), resource_path('js')] as $folder) {
            foreach (File::allFiles($folder) as $file) {
                $name = str_replace('\\', '/', $file->getRelativePathname());

                if (in_array($name, self::BULGARIAN_ONLY, true)) {
                    continue;
                }

                $text = str_replace(self::ALLOWED_WORDS, '', $file->getContents());
                $text = preg_replace_callback(
                    '/\{\{--.*?--\}\}/s',
                    fn (array $comment) => str_repeat("\n", substr_count($comment[0], "\n")),
                    $text,
                );

                foreach (explode("\n", $text) as $number => $line) {
                    if (preg_match('/\p{Cyrillic}/u', $line) === 1) {
                        $found[] = $name.':'.($number + 1).' '.trim($line);
                    }
                }
            }
        }

        $this->assertSame([], $found, 'Move this text to lang/bg and lang/en.');
    }

    /** A wrong or missing key shows up on the page as "messages.some_key". */
    public function test_every_key_in_the_code_has_a_text(): void
    {
        $missing = [];

        foreach ([app_path(), resource_path('views')] as $folder) {
            foreach (File::allFiles($folder) as $file) {
                preg_match_all("/(?:__|trans_choice|@lang)\(\s*'([a-z_]+\.[a-z0-9_.]+)'\s*[,)]/", $file->getContents(), $found);

                foreach ($found[1] as $key) {
                    if (! trans()->has($key, 'bg', false)) {
                        $missing[] = $file->getFilename().' '.$key;
                    }
                }
            }
        }

        $this->assertSame([], $missing, 'Add these keys to lang/bg and lang/en.');
    }

    public function test_both_languages_have_the_same_keys(): void
    {
        foreach (File::files(lang_path('bg')) as $file) {
            $name = $file->getFilenameWithoutExtension();

            // Laravel brings the English validation messages itself.
            if ($name === 'validation') {
                continue;
            }

            $this->assertSame(
                [],
                array_merge(
                    array_diff(array_keys(trans()->get($name, [], 'bg')), array_keys(trans()->get($name, [], 'en'))),
                    array_diff(array_keys(trans()->get($name, [], 'en')), array_keys(trans()->get($name, [], 'bg'))),
                ),
                $name,
            );
        }
    }
}
