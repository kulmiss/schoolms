<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

/**
 * Made-up names for demo people, by region. Demo only: none of these are real records.
 */
final class Names
{
    /**
     * @return array{female: list<string>, male: list<string>, family: list<string>}
     */
    public static function for(string $region): array
    {
        return match ($region) {
            'ethiopia' => [
                'female' => ['Tigist', 'Hana', 'Meron', 'Selam', 'Bethlehem', 'Liya', 'Ruth', 'Eden', 'Mahlet', 'Saron', 'Feven', 'Hiwot', 'Rahel', 'Mekdes', 'Yordanos', 'Kalkidan', 'Abeba', 'Tsion', 'Lidya', 'Netsanet'],
                'male' => ['Abebe', 'Dawit', 'Yonas', 'Kidus', 'Natnael', 'Samuel', 'Biniam', 'Henok', 'Eyob', 'Mikiyas', 'Robel', 'Bereket', 'Tewodros', 'Yared', 'Fitsum', 'Nahom', 'Amanuel', 'Kaleb', 'Ermias', 'Tesfaye'],
                // Ethiopian children take their father's first name; these are used as such.
                'family' => ['Haile', 'Bekele', 'Tadesse', 'Girma', 'Alemu', 'Kebede', 'Wolde', 'Assefa', 'Mengistu', 'Desta', 'Getachew', 'Mulugeta', 'Ayele', 'Tesfaye', 'Worku', 'Lemma', 'Negash', 'Abate', 'Gebre', 'Yohannes'],
            ],
            'somalia' => [
                'female' => ['Amina', 'Hodan', 'Fadumo', 'Nimco', 'Ayaan', 'Sahra', 'Hibo', 'Ifrah', 'Khadra', 'Ubah', 'Sagal', 'Deeqa', 'Muna', 'Ilhan', 'Ruqia', 'Hamdi', 'Najma', 'Ladan', 'Shukri', 'Asha'],
                'male' => ['Ahmed', 'Abdirahman', 'Mohamed', 'Hamse', 'Khadar', 'Mustafe', 'Abdi', 'Yusuf', 'Ismail', 'Omar', 'Bashir', 'Liban', 'Guled', 'Mahad', 'Samatar', 'Ilyas', 'Hassan', 'Faysal', 'Zakariye', 'Ayanle'],
                'family' => ['Warsame', 'Farah', 'Jama', 'Hirsi', 'Aden', 'Ismail', 'Yusuf', 'Abdi', 'Dahir', 'Egal', 'Duale', 'Nur', 'Guled', 'Elmi', 'Osman', 'Hersi', 'Mohamud', 'Ali', 'Samatar', 'Ahmed'],
            ],
            default => [
                'female' => ['Faith', 'Mercy', 'Sharon', 'Joy', 'Grace', 'Wanjiku', 'Akinyi', 'Chebet', 'Nafula', 'Zawadi', 'Amani', 'Imani', 'Neema', 'Halima', 'Esther', 'Purity', 'Cynthia', 'Brenda', 'Achieng', 'Nyokabi'],
                'male' => ['Brian', 'Kevin', 'Collins', 'Dennis', 'Ian', 'Kiprop', 'Otieno', 'Baraka', 'Juma', 'Musa', 'Felix', 'Victor', 'Samuel', 'Daniel', 'Emmanuel', 'Kamau', 'Kibet', 'Omondi', 'Wafula', 'Hassan'],
                'family' => ['Otieno', 'Wanjiru', 'Kamau', 'Mwangi', 'Odhiambo', 'Njoroge', 'Kiprop', 'Chebet', 'Mutua', 'Akinyi', 'Omondi', 'Kariuki', 'Wekesa', 'Achieng', 'Ndungu', 'Barasa', 'Hassan', 'Mohamed', 'Abdi', 'Muthoni'],
            ],
        };
    }
}
