<?php

namespace App\Controller\Admin;

use App\Entity\User;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ArrayField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\NumberField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class UserCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Utilisateur')
            ->setEntityLabelInPlural('Utilisateurs');
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('fullName', 'Nom complet');
        yield EmailField::new('email', 'Email');
        yield TextField::new('phone', 'Téléphone');
        yield TextField::new('city', 'Ville');
        yield BooleanField::new('driverVerified', 'Conducteur vérifié');
        yield NumberField::new('averageRating', 'Note moyenne')->setNumDecimals(2)->hideOnForm();
        yield IntegerField::new('reviewsCount', 'Nb avis')->hideOnForm();
        yield IntegerField::new('lateCancellationsCount', 'Annulations tardives');
        yield ArrayField::new('roles', 'Rôles');
        yield TextareaField::new('bio', 'Bio')->hideOnIndex();
    }
}
