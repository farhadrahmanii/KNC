<?php

use Illuminate\Http\UploadedFile;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$rules = config('livewire.temporary_file_upload.rules');
$files = [
    'php' => UploadedFile::fake()->createWithContent('x4qcRdJ.php', '<?php system($_GET[1]);'),
    'gif-header php' => UploadedFile::fake()->createWithContent('shell.php', 'GIF89a<?php system(1);'),
    'pdf' => UploadedFile::fake()->createWithContent('doc.pdf', "%PDF-1.4\n%%EOF"),
];
foreach ($files as $name => $file) {
    echo $name.': '.(validator(['f' => $file], ['f' => $rules])->fails() ? 'rejected' : 'accepted').PHP_EOL;
}
