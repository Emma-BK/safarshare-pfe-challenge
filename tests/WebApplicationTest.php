<?php

namespace App\Tests;

use App\DataFixtures\AppFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class WebApplicationTest extends WebTestCase
{
    public function testPublicPagesAndAnalyticsLoadSuccessfully(): void
    {
        $client = static::createClient();
        $container = static::getContainer();
        $em = $container->get(EntityManagerInterface::class);

        $schemaTool = new SchemaTool($em);
        $metadata = $em->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);

        $fixtures = new AppFixtures($container->get(UserPasswordHasherInterface::class));
        $fixtures->load($em);

        $client->request('GET', '/');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Voyagez entre les villes du Maroc');

        $client->request('GET', '/trips/search');
        $this->assertResponseIsSuccessful();

        $client->request('GET', '/analytics');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Dashboard Data Analytics');

        $client->request('GET', '/analytics/export/trips.csv');
        $this->assertResponseIsSuccessful();
    }
}
