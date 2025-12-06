<?php

namespace App\Controller;

use App\Entity\Customer;
use App\Entity\Subscription;
use App\Entity\SubscriptionPlan;
use App\Repository\CustomerRepository;
use App\Repository\SubscriptionPlanRepository;
use App\Repository\SubscriptionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/subscriptions')]
#[IsGranted('ROLE_USER')]
class CustomerSubscriptionController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $em,
        private SubscriptionPlanRepository $planRepository,
        private SubscriptionRepository $subscriptionRepository,
        private CustomerRepository $customerRepository,
    ) {
    }

    #[Route('', name: 'customer_subscriptions', methods: ['GET'])]
    public function index(): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $customer = $this->getOrCreateCustomerForUser();
        $plans = $this->planRepository->findBy(['active' => true]);
        $subscriptions = $this->subscriptionRepository->findBy(['customer' => $customer]);

        return $this->render('subscriptions/index.html.twig', [
            'plans' => $plans,
            'subscriptions' => $subscriptions,
        ]);
    }

    #[Route('/subscribe/{id}', name: 'customer_subscribe', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function subscribe(SubscriptionPlan $plan): RedirectResponse
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        if (!$plan->isActive()) {
            $this->addFlash('error', 'This subscription plan is not available.');
            return $this->redirectToRoute('customer_subscriptions');
        }

        $customer = $this->getOrCreateCustomerForUser();

        $existing = $this->subscriptionRepository->findOneBy([
            'customer' => $customer,
            'plan' => $plan,
            'status' => 'active',
        ]);

        if ($existing) {
            $this->addFlash('info', 'You already have an active subscription for this plan.');
            return $this->redirectToRoute('customer_subscriptions');
        }

        $subscription = new Subscription();
        $subscription->setCustomer($customer);
        $subscription->setPlan($plan);
        $subscription->setStatus('active');
        $subscription->setStartDate(new \DateTimeImmutable());
        $subscription->setCurrentPeriodStart(new \DateTimeImmutable());
        $subscription->setCurrentPeriodEnd($this->calculatePeriodEnd($plan->getBillingInterval()));
        $subscription->setCancelAtPeriodEnd(false);

        $this->em->persist($subscription);
        $this->em->flush();

        $this->addFlash('success', 'Subscription activated successfully.');

        return $this->redirectToRoute('customer_subscriptions');
    }

    private function getOrCreateCustomerForUser(): Customer
    {
        $user = $this->getUser();
        $email = method_exists($user, 'getEmail') ? $user->getEmail() : $user->getUserIdentifier();

        $customer = $this->customerRepository->findOneBy(['email' => $email]);
        if (!$customer) {
            $customer = new Customer();
            $customer->setEmail($email);
            $customer->setName($email);
            $customer->setPhone('N/A');
            $customer->setCreatedAt(new \DateTimeImmutable());
            $this->em->persist($customer);
            $this->em->flush();
        } else {
            // Ensure managed
            $this->em->flush();
        }

        return $customer;
    }

    private function calculatePeriodEnd(?string $billingInterval): \DateTimeImmutable
    {
        $start = new \DateTimeImmutable();
        return match ($billingInterval) {
            'weekly' => $start->modify('+7 days'),
            'monthly' => $start->modify('+1 month'),
            default => $start->modify('+1 month'),
        };
    }
}

