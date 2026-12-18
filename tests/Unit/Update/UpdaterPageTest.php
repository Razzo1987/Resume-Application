<?php

/*
| Texts of the progress page of the updater (resources/update/updater.php), which runs outside Laravel.
*/

require_once dirname(__DIR__, 3).'/resources/update/updater.php';

it('gives the progress script its texts as they are, safe for the script but not escaped for HTML', function () {
    $config = json_decode(resume_updater_script_config([
        'token' => 'abc',
        'next' => 3,
        'total' => 10,
        'strings' => ['done' => "File aggiornati, completo l'aggiornamento...", 'retry' => '</script><b>"Riprova"</b>'],
    ]), true);

    expect($config['done'])->toBe("File aggiornati, completo l'aggiornamento...")
        ->and($config['retry'])->toBe('</script><b>"Riprova"</b>')
        ->and(resume_updater_script_config(['token' => 'abc', 'next' => 0, 'strings' => ['retry' => '</script>']]))
        ->not->toContain('</script>')
        ->and(resume_updater_text(['strings' => ['title' => "L'aggiornamento"]], 'title', ''))->toBe('L&#039;aggiornamento');
});
