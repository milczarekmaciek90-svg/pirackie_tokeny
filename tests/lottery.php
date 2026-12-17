<?php

declare(strict_types=1);

use App\Controller\LotteryController;
use App\Entity\CosmeticItem;
use App\Entity\User;
use App\Form\CityType;
use App\Form\ForecastType;
use App\Form\WeatherStationType;
use App\Kernel;
use App\Service\LotteryService;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

require dirname(__DIR__).'/vendor/autoload.php';

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

$_SERVER['DATABASE_URL'] = $_ENV['DATABASE_URL'] = 'sqlite:///:memory:';
$_SERVER['APP_SECRET'] = 'test';
$kernel = new Kernel('test', true);
$kernel->boot();
$services = $kernel->getContainer()->get('test.service_container');
$em = $services->get('doctrine')->getManager();
$db = $em->getConnection();
(new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());

foreach ([
    [CityType::class, 'latitude', '91'],
    [WeatherStationType::class, 'city', '999'],
    [ForecastType::class, 'humidity', '101'],
] as [$type, $field, $value]) {
    $form = $services->get('form.factory')->create($type, null, ['csrf_protection' => false]);
    $form->submit([$field => $value], false);
    check(!$form->get($field)->isValid(), "Formularz zaakceptował błędne pole $field");
}

$lottery = $services->get(LotteryService::class);
$cost = $lottery->getSpinCost();
$user = (new User())->setEmail('test@example.com')->setUsername('test')->setTokenBalance($cost);
$item = (new CosmeticItem())->setName('Test')->setAssetPath('/test')->setDropWeight(1);
$em->persist($user);
$em->persist($item);
$em->flush();

$request = Request::create('/api/lottery/spin', 'POST');
$request->setSession(new Session(new MockArraySessionStorage()));
$services->get('request_stack')->push($request);
$controller = $services->get(LotteryController::class);
check($controller->spin($request, $user)->getStatusCode() === 403, 'Losowanie bez CSRF');

$request->headers->set('X-CSRF-TOKEN', $services->get('security.csrf.token_manager')->getToken('lottery_spin')->getValue());
$request->request->replace(['cost' => 0, 'item_id' => 999]);
$response = $controller->spin($request, $user);
check($response->getStatusCode() === 200, 'Odrzucono poprawne losowanie');
$result = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
check($result['item']['id'] === $item->getId(), 'Nagroda spoza puli');
check($db->fetchOne('SELECT saldo_tokenow FROM uzytkownik') === 0, 'Błędne saldo');
check($db->fetchOne('SELECT ilosc FROM ekwipunek') === 1, 'Nie zapisano nagrody');

try {
    $lottery->drawForUser($user);
    throw new RuntimeException('Losowanie bez tokenów');
} catch (DomainException) {
    check($db->fetchOne('SELECT ilosc FROM ekwipunek') === 1, 'Przyznano darmową nagrodę');
}

$em = $services->get('doctrine')->resetManager();
$db->executeStatement('UPDATE uzytkownik SET saldo_tokenow = ?', [$cost]);
$db->executeStatement("CREATE TRIGGER fail_reward AFTER UPDATE ON ekwipunek
    BEGIN SELECT RAISE(ABORT, 'reward_error'); END");

try {
    $lottery->drawForUser($em->find(User::class, $user->getId()));
    throw new RuntimeException('Oczekiwano błędu zapisu nagrody');
} catch (Doctrine\DBAL\Exception $e) {
    check(str_contains($e->getMessage(), 'reward_error'), $e->getMessage());
    check($db->fetchOne('SELECT saldo_tokenow FROM uzytkownik') === $cost, 'Utracono tokeny');
    check($db->fetchOne('SELECT ilosc FROM ekwipunek') === 1, 'Zapisano nagrodę mimo błędu');
}

echo "OK — formularze, CSRF, losowanie, saldo i wycofanie transakcji\n";
