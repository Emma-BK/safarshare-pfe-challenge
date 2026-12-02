<?php

namespace App\Controller\Admin;

use App\Entity\TripStop;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\NumberField;

class TripStopCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return TripStop::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Étape')
            ->setEntityLabelInPlural('Étapes des trajets');
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield AssociationField::new('trip', 'Trajet');
        yield AssociationField::new('city', 'Ville');
        yield IntegerField::new('stopOrder', 'Ordre');
        yield DateTimeField::new('departureAt', 'Heure de passage');
        yield NumberField::new('distanceFromStartKm', 'Distance cumulée (km)')->setNumDecimals(1);
        yield NumberField::new('priceFromStart', 'Prix cumulé (MAD)')->setNumDecimals(2);
    }
}
