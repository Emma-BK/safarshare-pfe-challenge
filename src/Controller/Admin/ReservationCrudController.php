<?php

namespace App\Controller\Admin;

use App\Entity\Reservation;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\NumberField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class ReservationCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Reservation::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Réservation')
            ->setEntityLabelInPlural('Réservations')
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield AssociationField::new('trip', 'Trajet');
        yield AssociationField::new('passenger', 'Passager');
        yield AssociationField::new('boardingStop', 'Montée');
        yield AssociationField::new('alightingStop', 'Descente');
        yield IntegerField::new('seatsBooked', 'Places');
        yield NumberField::new('totalPrice', 'Montant (MAD)')->setNumDecimals(2);
        yield NumberField::new('refundAmount', 'Remboursement (MAD)')->setNumDecimals(2);
        yield ChoiceField::new('status', 'Statut')->setChoices([
            'Confirmée' => Reservation::STATUS_CONFIRMED,
            'Terminée' => Reservation::STATUS_COMPLETED,
            'Annulée passager' => Reservation::STATUS_CANCELLED_BY_PASSENGER,
            'Annulée conducteur' => Reservation::STATUS_CANCELLED_BY_DRIVER,
        ]);
        yield TextField::new('paymentReference', 'Réf. paiement');
        yield DateTimeField::new('createdAt', 'Créée le')->hideOnForm();
    }
}
