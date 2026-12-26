<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

/**
 * Ready from day one. The code never changes, so rules keep working when a company renames one.
 * The words help to choose a category from a typed line, a bill or a bank line.
 */
final class StartingCategories
{
    /** @var array<string, array<string, array{0: string, 1: string, 2?: string}>> group => code => [name, words, kind] */
    public const ALL = [
        'Office running' => [
            'rent' => ['Rent or workspace', 'rent coworking cowork workspace wework awfis'],
            'electricity' => ['Electricity', 'electricity power bescom tneb msedcl tangedco adani tata-power eb'],
            'water' => ['Water', 'water bisleri tanker'],
            'internet' => ['Internet', 'internet broadband wifi act-fibernet airtel-fiber jiofiber hathway'],
            'phone' => ['Phone', 'phone mobile-bill recharge airtel jio vodafone'],
            'housekeeping' => ['Housekeeping', 'housekeeping cleaning cleaner sweeper maid'],
            'security' => ['Security', 'security guard cctv'],
            'office_maintenance' => ['Office maintenance', 'maintenance plumber electrician carpenter painting pest'],
        ],
        'Pantry and staff' => [
            'pantry' => ['Pantry and groceries', 'pantry grocery groceries milk provisions bigbasket blinkit zepto dmart kirana supermarket'],
            'tea' => ['Tea and snacks', 'tea tea-stall coffee chai snacks bakery'],
            'staff_meals' => ['Staff meals', 'lunch dinner staff-lunch tiffin swiggy zomato meals canteen'],
            'staff_welfare' => ['Staff welfare', 'welfare medical birthday celebration'],
            'gifts' => ['Gifts and events', 'gift gifts diwali party team-outing retreat'],
            'training' => ['Training', 'training course udemy coursera workshop certification'],
        ],
        'Office supplies' => [
            'stationery' => ['Stationery', 'stationery stationary paper pen notebook files'],
            'printing' => ['Printing', 'printing print xerox photocopy visiting-cards'],
            'courier' => ['Courier', 'courier dtdc bluedart delhivery speed-post india-post porter dunzo'],
            'small_equipment' => ['Small equipment', 'mouse keyboard cable charger adapter headset'],
        ],
        'Travel and stay' => [
            'hotel' => ['Hotel stay', 'hotel-stay lodging oyo room stay'],
            'flight' => ['Flight', 'flight airfare indigo air-india vistara akasa makemytrip'],
            'train_bus' => ['Train and bus', 'train irctc bus redbus railway'],
            'taxi' => ['Taxi and auto', 'taxi auto cab uber ola rapido rickshaw metro'],
            'fuel' => ['Fuel', 'fuel petrol diesel hpcl bpcl indian-oil iocl shell'],
            'parking' => ['Parking and toll', 'parking toll fastag'],
            'travel_food' => ['Food while travelling', 'travel-food'],
        ],
        'People' => [
            'salaries' => ['Salaries', 'salary salaries payroll wages'],
            'pf_esi' => ['PF and ESI', 'pf esi epfo esic provident'],
            'bonus' => ['Bonus', 'bonus incentive'],
            'freelancers' => ['Freelancers', 'freelancer freelance contractor'],
            'recruitment' => ['Recruitment', 'recruitment naukri linkedin-jobs hiring'],
            'staff_insurance' => ['Staff insurance', 'mediclaim group-insurance'],
        ],
        'Software and IT' => [
            'software' => ['Software', 'software subscription license adobe microsoft google-workspace slack zoom figma github jira notion canva'],
            'hosting' => ['Hosting', 'hosting aws amazon-web-services azure gcp google-cloud digitalocean hostinger vercel netlify'],
            'domains' => ['Domains', 'domain godaddy namecheap'],
            'computer_repair' => ['Computer repair', 'repair laptop-repair printer-repair service-center'],
            'it_support' => ['IT support', 'it-support amc networking'],
        ],
        'Sales and marketing' => [
            'advertising' => ['Advertising', 'advertising ads google-ads facebook meta-ads linkedin-ads hoarding'],
            'website' => ['Website', 'website seo'],
            'events' => ['Events', 'event conference exhibition expo-stall expo'],
            'commission' => ['Commission', 'commission brokerage referral'],
            'customer_meals' => ['Customer meals', 'client-lunch client-dinner client-meal customer-meal prospect client customer'],
        ],
        'Professional' => [
            'ca_fees' => ['CA fees', 'ca-fees audit chartered accountant-fees gst-filing'],
            'legal' => ['Legal', 'legal lawyer advocate notary stamp-duty'],
            'consultants' => ['Consultants', 'consultant consulting advisory'],
            'licences' => ['Registrations and licences', 'licence license-fee registration trademark roc mca'],
        ],
        'Finance and tax' => [
            'bank_charges' => ['Bank and card charges', 'bank-charge bank-charges sms-charges card-fee annual-fee processing-fee'],
            'interest' => ['Interest', 'interest'],
            'exchange_loss' => ['Exchange loss', 'exchange-loss forex'],
            'gst' => ['GST', 'gst-payment gst-challan cgst sgst igst', 'transfer'],
            'tds' => ['TDS', 'tds tds-challan', 'transfer'],
            'other_taxes' => ['Other taxes', 'professional-tax income-tax advance-tax property-tax'],
            'late_fees' => ['Late fees', 'late-fee penalty fine'],
        ],
        'Insurance and repairs' => [
            'insurance' => ['Business insurance', 'insurance policy premium'],
            'repairs' => ['Repairs', 'repairs ac-service'],
            'vehicle' => ['Vehicle maintenance', 'vehicle car-service bike-service tyre'],
        ],
        'Equipment' => [
            'computers' => ['Computers', 'laptop computer macbook desktop monitor server', 'equipment'],
            'furniture' => ['Furniture', 'furniture chair table desk ikea', 'equipment'],
            'vehicles' => ['Vehicles', 'car bike scooter', 'equipment'],
        ],
        'Not an expense' => [
            'own_transfer' => ['Own transfer', 'self own-transfer', 'transfer'],
            'card_payment' => ['Card payment', 'credit-card-payment cc-payment', 'transfer'],
            'loan' => ['Loan repayment', 'loan emi principal', 'transfer'],
            'deposit' => ['Deposit', 'deposit security-deposit fd', 'transfer'],
            'owner_money' => ['Owner\'s money', 'drawings capital', 'transfer'],
            'refund' => ['Refund', 'refund', 'transfer'],
        ],
        'Other' => [
            'other' => ['Other', 'misc miscellaneous'],
        ],
    ];

    public const PRIVATE = ['salaries', 'bonus'];
}
