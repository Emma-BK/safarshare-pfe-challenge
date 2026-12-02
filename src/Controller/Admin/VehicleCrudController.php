<?php

namespace App\Controller\Admin;

use App\Entity\Vehicle;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class VehicleCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Vehicle::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Véhicule')
            ->setEntityLabelInPlural('Véhicules');
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield AssociationField::new('owner', 'Propriétaire');
        yield TextField::new('brand', 'Marque');
        yield TextField::new('model', 'Modèle');
        yield IntegerField::new('year', 'Année');
        yield TextField::new('color', 'Couleur');
        yield TextField::new('plateNumber', 'Immatriculation');
        yield IntegerField::new('seatsCapacity', 'Places passagers');
        yield ChoiceField::new('fuelType', 'Carburant')->setChoices(array_combine(Vehicle::FUEL_TYPES, Vehicle::FUEL_TYPES));
        yield ChoiceField::new('comfortLevel', 'Confort')->setChoices(array_combine(Vehicle::COMFORT_LEVELS, Vehicle::COMFORT_LEVELS));
    }
}
