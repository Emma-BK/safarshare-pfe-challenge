<?php

namespace App\Controller\Admin;

use App\Entity\Trip;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\NumberField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class TripCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Trip::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Trajet')
            ->setEntityLabelInPlural('Trajets')
            ->setDefaultSort(['departureTime' => 'DESC']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('title', 'Itinéraire');
        yield AssociationField::new('driver', 'Conducteur');
        yield AssociationField::new('vehicle', 'Véhicule');
        yield DateTimeField::new('departureTime', 'Départ');
        yield IntegerField::new('totalSeats', 'Places');
        yield NumberField::new('totalDistanceKm', 'Distance (km)')->setNumDecimals(1);
        yield IntegerField::new('estimatedDurationMinutes', 'Durée (min)');
        yield NumberField::new('suggestedPriceTotal', 'Prix suggéré (MAD)')->setNumDecimals(2);
        yield ChoiceField::new('status', 'Statut')->setChoices([
            'Publié' => Trip::STATUS_PUBLISHED,
            'Terminé' => Trip::STATUS_COMPLETED,
            'Annulé' => Trip::STATUS_CANCELLED,
        ]);
        yield BooleanField::new('luggageAllowed', 'Bagages')->hideOnIndex();
        yield BooleanField::new('smokingAllowed', 'Fumeur')->hideOnIndex();
    }
}
