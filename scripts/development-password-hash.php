<?php

declare(strict_types=1);

// Local operator utility. No application bootstrap, database or network connection.
require dirname(__DIR__).'/vendor/autoload.php';

use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Question\Question;

$input = new ArgvInput;
$output = new ConsoleOutput;
if (! $input->isInteractive() || ! stream_isatty(STDIN)) {
    $output->writeln('<error>Run in an interactive terminal. Do not pass passwords as arguments.</error>');
    exit(1);
}
$helper = new QuestionHelper;
$ask = static function (string $label) use ($helper, $input, $output): mixed {
    $question = new Question($label);
    $question->setHidden(true);
    $question->setHiddenFallback(false);

    return $helper->ask($input, $output, $question);
};
$password = $ask('New development sign-in password (16–72 bytes; hidden): ');
$confirmation = $ask('Confirm password (hidden): ');
if (! is_string($password) || strlen($password) < 16 || strlen($password) > 72
    || preg_match('/[\r\n]/', $password) || ! is_string($confirmation) || ! hash_equals($password, $confirmation)) {
    $output->writeln('<error>Password length or confirmation invalid.</error>');
    exit(1);
}
$hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
unset($password, $confirmation);
$output->writeln('Copy only the next line to Render DEVELOPMENT_BOOTSTRAP_PASSWORD_HASH. Do not paste it in chat:');
$output->writeln($hash);
