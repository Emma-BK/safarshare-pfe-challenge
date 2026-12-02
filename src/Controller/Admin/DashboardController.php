<?php

namespace App\Controller\Admin;

use App\Entity\City;
use App\Entity\Reservation;
use App\Entity\Review;
use App\Entity\Trip;
use App\Entity\TripStop;
use App\Entity\User;
use App\Entity\Vehicle;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
class DashboardController extends AbstractDashboardController
{
    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig');
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('SafarShare — Back-Office');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord Admin', 'fa fa-home');
        yield MenuItem::linkToRoute('Retour à la plateforme', 'fa fa-arrow-left', 'app_home');
        yield MenuItem::linkToRoute('Dashboard Analytics & IA', 'fa fa-chart-line', 'app_analytics');

        yield MenuItem::section('Réseau & Géographie');
        yield MenuItem::linkToCrud('Villes', 'fa fa-city', City::class);
        yield MenuItem::linkToCrud('Trajets', 'fa fa-route', Trip::class);
        yield MenuItem::linkToCrud('Étapes des trajets', 'fa fa-map-pin', TripStop::class);

        yield MenuItem::section('Utilisateurs & Flotte');
        yield MenuItem::linkToCrud('Utilisateurs', 'fa fa-users', User::class);
        yield MenuItem::linkToCrud('Véhicules', 'fa fa-car', Vehicle::class);

        yield MenuItem::section('Activité & Confiance');
        yield MenuItem::linkToCrud('Réservations', 'fa fa-ticket', Reservation::class);
        yield MenuItem::linkToCrud('Avis & Notes', 'fa fa-star', Review::class);
    }
}
