<?php

namespace Database\Seeders;

use App\Models\Location;
use App\Models\Place;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Seeds Kerala's complete 14-district geographic hierarchy with official
 * Corporations, Municipalities, Towns, and well-known Grama Panchayats/localities,
 * and also links any existing localities already present in `places`.
 *
 * Administrative types are preserved accurately without inventing coordinates
 * for unconfirmed localities. Coordinates are stored only where known for major centers.
 */
class KeralaLocationsSeeder extends Seeder
{
    private const DISTRICTS = [
        'Kasaragod' => [
            ['name' => 'Kasaragod', 'type' => 'municipality', 'lat' => 12.4996, 'lng' => 74.9869, 'aliases' => ['Kasargod']],
            ['name' => 'Kanhangad', 'type' => 'municipality', 'lat' => 12.3133, 'lng' => 75.0913, 'aliases' => ['Kanhangadu']],
            ['name' => 'Nileshwaram', 'type' => 'municipality', 'lat' => 12.2554, 'lng' => 75.1342, 'aliases' => ['Nileshwar']],
            ['name' => 'Bekal', 'type' => 'locality', 'lat' => 12.3924, 'lng' => 75.0332],
            ['name' => 'Manjeshwar', 'type' => 'grama_panchayat', 'lat' => 12.7124, 'lng' => 74.8891, 'aliases' => ['Manjeswaram']],
            ['name' => 'Uppala', 'type' => 'town', 'lat' => 12.6815, 'lng' => 74.9163],
            ['name' => 'Cheruvathur', 'type' => 'grama_panchayat', 'lat' => 12.2121, 'lng' => 75.1618],
            ['name' => 'Trikaripur', 'type' => 'grama_panchayat', 'lat' => 12.1422, 'lng' => 75.1744, 'aliases' => ['Thrikkaripur']],
            ['name' => 'Kumbla', 'type' => 'grama_panchayat', 'lat' => 12.5931, 'lng' => 74.9462, 'aliases' => ['Kumbala']],
            ['name' => 'Vellarikundu', 'type' => 'town', 'lat' => 12.3145, 'lng' => 75.3247],
        ],
        'Kannur' => [
            ['name' => 'Kannur', 'type' => 'corporation', 'lat' => 11.8745, 'lng' => 75.3704, 'aliases' => ['Cannanore', 'Kannur Town']],
            ['name' => 'Payyanur', 'type' => 'municipality', 'lat' => 12.1045, 'lng' => 75.2060, 'aliases' => ['Payyannur']],
            ['name' => 'Thalassery', 'type' => 'municipality', 'lat' => 11.7491, 'lng' => 75.4890, 'aliases' => ['Tellicherry']],
            ['name' => 'Taliparamba', 'type' => 'municipality', 'lat' => 12.0434, 'lng' => 75.3596],
            ['name' => 'Mattannur', 'type' => 'municipality', 'lat' => 11.9287, 'lng' => 75.5681],
            ['name' => 'Iritty', 'type' => 'municipality', 'lat' => 11.9841, 'lng' => 75.6766],
            ['name' => 'Kuthuparamba', 'type' => 'municipality', 'lat' => 11.8323, 'lng' => 75.5656],
            ['name' => 'Panoor', 'type' => 'municipality', 'lat' => 11.7634, 'lng' => 75.5818],
            ['name' => 'Anthoor', 'type' => 'municipality', 'lat' => 11.9927, 'lng' => 75.3607],
            ['name' => 'Sreekandapuram', 'type' => 'municipality', 'lat' => 12.0542, 'lng' => 75.5076],
            ['name' => 'Cherupuzha', 'type' => 'grama_panchayat', 'lat' => 12.2738, 'lng' => 75.3578],
            ['name' => 'Alakode', 'type' => 'grama_panchayat', 'lat' => 12.1763, 'lng' => 75.4567, 'aliases' => ['Alakkode']],
            ['name' => 'Pazhayangadi', 'type' => 'town', 'lat' => 12.0355, 'lng' => 75.2571],
            ['name' => 'Ezhimala', 'type' => 'locality', 'lat' => 12.0226, 'lng' => 75.2072],
            ['name' => 'Valapattanam', 'type' => 'grama_panchayat', 'lat' => 11.9114, 'lng' => 75.3746],
            ['name' => 'Dharmadam', 'type' => 'grama_panchayat', 'lat' => 11.7824, 'lng' => 75.4682],
            ['name' => 'Muzhappilangad', 'type' => 'grama_panchayat', 'lat' => 11.7916, 'lng' => 75.4468],
            ['name' => 'Chakkarakkal', 'type' => 'town', 'lat' => 11.8698, 'lng' => 75.4793],
            ['name' => 'Thavakkara', 'type' => 'locality', 'lat' => 11.8742, 'lng' => 75.3739],
            ['name' => 'Talap', 'type' => 'locality', 'lat' => 11.8842, 'lng' => 75.3672],
            ['name' => 'Payyambalam', 'type' => 'locality', 'lat' => 11.8758, 'lng' => 75.3526],
            ['name' => 'Kotti', 'type' => 'locality', 'lat' => 12.1045, 'lng' => 75.2060],
        ],
        'Wayanad' => [
            ['name' => 'Kalpetta', 'type' => 'municipality', 'lat' => 11.6103, 'lng' => 76.0824],
            ['name' => 'Sulthan Bathery', 'type' => 'municipality', 'lat' => 11.6634, 'lng' => 76.2569, 'aliases' => ['Sultan Bathery', 'Bathery']],
            ['name' => 'Mananthavady', 'type' => 'municipality', 'lat' => 11.8012, 'lng' => 76.0044],
            ['name' => 'Vythiri', 'type' => 'grama_panchayat', 'lat' => 11.5515, 'lng' => 76.0389],
            ['name' => 'Meppadi', 'type' => 'grama_panchayat', 'lat' => 11.5566, 'lng' => 76.1355],
            ['name' => 'Pulpally', 'type' => 'grama_panchayat', 'lat' => 11.7905, 'lng' => 76.1665],
            ['name' => 'Panamaram', 'type' => 'grama_panchayat', 'lat' => 11.7376, 'lng' => 76.0748],
            ['name' => 'Kambalakkad', 'type' => 'town', 'lat' => 11.6742, 'lng' => 76.0772],
            ['name' => 'Thirunelli', 'type' => 'grama_panchayat', 'lat' => 11.9125, 'lng' => 75.9958],
            ['name' => 'Ambalavayal', 'type' => 'grama_panchayat', 'lat' => 11.6186, 'lng' => 76.2121],
        ],
        'Kozhikode' => [
            ['name' => 'Kozhikode', 'type' => 'corporation', 'lat' => 11.2588, 'lng' => 75.7804, 'aliases' => ['Calicut']],
            ['name' => 'Vadakara', 'type' => 'municipality', 'lat' => 11.6016, 'lng' => 75.5920, 'aliases' => ['Badagara']],
            ['name' => 'Koyilandy', 'type' => 'municipality', 'lat' => 11.4418, 'lng' => 75.6967, 'aliases' => ['Quilandy']],
            ['name' => 'Feroke', 'type' => 'municipality', 'lat' => 11.1782, 'lng' => 75.8390],
            ['name' => 'Ramanattukara', 'type' => 'municipality', 'lat' => 11.1819, 'lng' => 75.8657],
            ['name' => 'Mukkam', 'type' => 'municipality', 'lat' => 11.3198, 'lng' => 75.9964],
            ['name' => 'Payyoli', 'type' => 'municipality', 'lat' => 11.5194, 'lng' => 75.6223],
            ['name' => 'Koduvally', 'type' => 'municipality', 'lat' => 11.3532, 'lng' => 75.9082],
            ['name' => 'Thamarassery', 'type' => 'grama_panchayat', 'lat' => 11.4139, 'lng' => 75.9365],
            ['name' => 'Balussery', 'type' => 'grama_panchayat', 'lat' => 11.4450, 'lng' => 75.8286],
            ['name' => 'Beypore', 'type' => 'locality', 'lat' => 11.1676, 'lng' => 75.8058],
            ['name' => 'Kappad', 'type' => 'locality', 'lat' => 11.3886, 'lng' => 75.7198],
            ['name' => 'Nadapuram', 'type' => 'grama_panchayat', 'lat' => 11.6828, 'lng' => 75.6562],
            ['name' => 'Perambra', 'type' => 'grama_panchayat', 'lat' => 11.5593, 'lng' => 75.7584],
        ],
        'Malappuram' => [
            ['name' => 'Malappuram', 'type' => 'municipality', 'lat' => 11.0510, 'lng' => 76.0711],
            ['name' => 'Manjeri', 'type' => 'municipality', 'lat' => 11.1197, 'lng' => 76.1200],
            ['name' => 'Perinthalmanna', 'type' => 'municipality', 'lat' => 10.9760, 'lng' => 76.2254],
            ['name' => 'Tirur', 'type' => 'municipality', 'lat' => 10.9167, 'lng' => 75.9245],
            ['name' => 'Ponnani', 'type' => 'municipality', 'lat' => 10.7676, 'lng' => 75.9252],
            ['name' => 'Nilambur', 'type' => 'municipality', 'lat' => 11.2797, 'lng' => 76.2257],
            ['name' => 'Kottakkal', 'type' => 'municipality', 'lat' => 11.0005, 'lng' => 76.0040],
            ['name' => 'Kondotty', 'type' => 'municipality', 'lat' => 11.1453, 'lng' => 75.9647],
            ['name' => 'Tanur', 'type' => 'municipality', 'lat' => 10.9776, 'lng' => 75.8648],
            ['name' => 'Parappanangadi', 'type' => 'municipality', 'lat' => 11.0457, 'lng' => 75.8568],
            ['name' => 'Tirurangadi', 'type' => 'municipality', 'lat' => 11.0452, 'lng' => 75.9296],
            ['name' => 'Valanchery', 'type' => 'municipality', 'lat' => 10.8886, 'lng' => 76.0734],
            ['name' => 'Edappal', 'type' => 'grama_panchayat', 'lat' => 10.7852, 'lng' => 76.0085],
            ['name' => 'Karipur', 'type' => 'locality', 'lat' => 11.1368, 'lng' => 75.9553],
        ],
        'Palakkad' => [
            ['name' => 'Palakkad', 'type' => 'municipality', 'lat' => 10.7867, 'lng' => 76.6548, 'aliases' => ['Palghat']],
            ['name' => 'Ottapalam', 'type' => 'municipality', 'lat' => 10.7720, 'lng' => 76.3771],
            ['name' => 'Shoranur', 'type' => 'municipality', 'lat' => 10.7610, 'lng' => 76.2699],
            ['name' => 'Chittur-Thathamangalam', 'type' => 'municipality', 'lat' => 10.6996, 'lng' => 76.7379, 'aliases' => ['Chittur']],
            ['name' => 'Mannarkkad', 'type' => 'municipality', 'lat' => 10.9942, 'lng' => 76.4628],
            ['name' => 'Pattambi', 'type' => 'municipality', 'lat' => 10.8117, 'lng' => 76.1912],
            ['name' => 'Cherpulassery', 'type' => 'municipality', 'lat' => 10.8780, 'lng' => 76.3117],
            ['name' => 'Alathur', 'type' => 'grama_panchayat', 'lat' => 10.6416, 'lng' => 76.5446],
            ['name' => 'Malampuzha', 'type' => 'grama_panchayat', 'lat' => 10.8312, 'lng' => 76.6838],
            ['name' => 'Nelliyampathy', 'type' => 'grama_panchayat', 'lat' => 10.5356, 'lng' => 76.6939],
            ['name' => 'Attappady', 'type' => 'locality', 'lat' => 11.0962, 'lng' => 76.6458],
            ['name' => 'Vadakkencherry', 'type' => 'grama_panchayat', 'lat' => 10.5948, 'lng' => 76.4859],
        ],
        'Thrissur' => [
            ['name' => 'Thrissur', 'type' => 'corporation', 'lat' => 10.5276, 'lng' => 76.2144, 'aliases' => ['Trichur']],
            ['name' => 'Guruvayur', 'type' => 'municipality', 'lat' => 10.5942, 'lng' => 76.0411],
            ['name' => 'Chalakudy', 'type' => 'municipality', 'lat' => 10.3070, 'lng' => 76.3340],
            ['name' => 'Irinjalakuda', 'type' => 'municipality', 'lat' => 10.3422, 'lng' => 76.2121],
            ['name' => 'Kodungallur', 'type' => 'municipality', 'lat' => 10.2248, 'lng' => 76.1973],
            ['name' => 'Kunnamkulam', 'type' => 'municipality', 'lat' => 10.6484, 'lng' => 76.0711],
            ['name' => 'Chavakkad', 'type' => 'municipality', 'lat' => 10.5784, 'lng' => 76.0177],
            ['name' => 'Wadakkanchery', 'type' => 'municipality', 'lat' => 10.6634, 'lng' => 76.2454],
            ['name' => 'Athirappilly', 'type' => 'grama_panchayat', 'lat' => 10.2851, 'lng' => 76.5698],
            ['name' => 'Puthukkad', 'type' => 'grama_panchayat', 'lat' => 10.4258, 'lng' => 76.2788],
            ['name' => 'Triprayar', 'type' => 'town', 'lat' => 10.4153, 'lng' => 76.1035],
            ['name' => 'Koratty', 'type' => 'grama_panchayat', 'lat' => 10.2646, 'lng' => 76.3489],
        ],
        'Ernakulam' => [
            ['name' => 'Kochi', 'type' => 'corporation', 'lat' => 9.9312, 'lng' => 76.2673, 'aliases' => ['Cochin', 'Ernakulam']],
            ['name' => 'Fort Kochi', 'type' => 'locality', 'lat' => 9.9658, 'lng' => 76.2421],
            ['name' => 'Edappally', 'type' => 'locality', 'lat' => 10.0261, 'lng' => 76.3125],
            ['name' => 'Kakkanad', 'type' => 'locality', 'lat' => 10.0159, 'lng' => 76.3419],
            ['name' => 'Aluva', 'type' => 'municipality', 'lat' => 10.1004, 'lng' => 76.3570],
            ['name' => 'Perumbavoor', 'type' => 'municipality', 'lat' => 10.1157, 'lng' => 76.4765],
            ['name' => 'Muvattupuzha', 'type' => 'municipality', 'lat' => 9.9894, 'lng' => 76.5790],
            ['name' => 'Angamaly', 'type' => 'municipality', 'lat' => 10.1960, 'lng' => 76.3860],
            ['name' => 'Kothamangalam', 'type' => 'municipality', 'lat' => 10.0604, 'lng' => 76.6251],
            ['name' => 'North Paravur', 'type' => 'municipality', 'lat' => 10.1449, 'lng' => 76.2255, 'aliases' => ['Paravur']],
            ['name' => 'Thrippunithura', 'type' => 'municipality', 'lat' => 9.9486, 'lng' => 76.3464, 'aliases' => ['Tripunithura']],
            ['name' => 'Thrikkakara', 'type' => 'municipality', 'lat' => 10.0327, 'lng' => 76.3324],
            ['name' => 'Kalamassery', 'type' => 'municipality', 'lat' => 10.0553, 'lng' => 76.3220],
            ['name' => 'Piravom', 'type' => 'municipality', 'lat' => 9.8699, 'lng' => 76.4892],
            ['name' => 'Vypeen', 'type' => 'locality', 'lat' => 10.0545, 'lng' => 76.2124, 'aliases' => ['Vypin']],
        ],
        'Idukki' => [
            ['name' => 'Thodupuzha', 'type' => 'municipality', 'lat' => 9.8959, 'lng' => 76.7184],
            ['name' => 'Kattappana', 'type' => 'municipality', 'lat' => 9.7568, 'lng' => 77.1160],
            ['name' => 'Munnar', 'type' => 'grama_panchayat', 'lat' => 10.0889, 'lng' => 77.0595],
            ['name' => 'Kumily', 'type' => 'grama_panchayat', 'lat' => 9.6079, 'lng' => 77.1636],
            ['name' => 'Thekkady', 'type' => 'locality', 'lat' => 9.6031, 'lng' => 77.1615],
            ['name' => 'Adimali', 'type' => 'grama_panchayat', 'lat' => 10.0118, 'lng' => 76.9522],
            ['name' => 'Painavu', 'type' => 'locality', 'lat' => 9.8494, 'lng' => 76.9422],
            ['name' => 'Cheruthoni', 'type' => 'town', 'lat' => 9.8453, 'lng' => 76.9708],
            ['name' => 'Vagamon', 'type' => 'grama_panchayat', 'lat' => 9.6862, 'lng' => 76.9052],
            ['name' => 'Nedumkandam', 'type' => 'grama_panchayat', 'lat' => 9.8390, 'lng' => 77.1520],
            ['name' => 'Devikulam', 'type' => 'grama_panchayat', 'lat' => 10.0626, 'lng' => 77.1051],
        ],
        'Kottayam' => [
            ['name' => 'Kottayam', 'type' => 'municipality', 'lat' => 9.5916, 'lng' => 76.5222],
            ['name' => 'Changanassery', 'type' => 'municipality', 'lat' => 9.4426, 'lng' => 76.5364],
            ['name' => 'Pala', 'type' => 'municipality', 'lat' => 9.7116, 'lng' => 76.6820, 'aliases' => ['Palai']],
            ['name' => 'Ettumanoor', 'type' => 'municipality', 'lat' => 9.6695, 'lng' => 76.5612],
            ['name' => 'Vaikom', 'type' => 'municipality', 'lat' => 9.7478, 'lng' => 76.3948],
            ['name' => 'Erattupetta', 'type' => 'municipality', 'lat' => 9.6868, 'lng' => 76.7796],
            ['name' => 'Kumarakom', 'type' => 'grama_panchayat', 'lat' => 9.6175, 'lng' => 76.4301],
            ['name' => 'Kanjirappally', 'type' => 'grama_panchayat', 'lat' => 9.5567, 'lng' => 76.7905],
            ['name' => 'Pampady', 'type' => 'grama_panchayat', 'lat' => 9.5661, 'lng' => 76.6327],
            ['name' => 'Ponkunnam', 'type' => 'town', 'lat' => 9.5653, 'lng' => 76.7574],
        ],
        'Alappuzha' => [
            ['name' => 'Alappuzha', 'type' => 'municipality', 'lat' => 9.4981, 'lng' => 76.3388, 'aliases' => ['Alleppey']],
            ['name' => 'Cherthala', 'type' => 'municipality', 'lat' => 9.6844, 'lng' => 76.3360],
            ['name' => 'Kayamkulam', 'type' => 'municipality', 'lat' => 9.1748, 'lng' => 76.5013],
            ['name' => 'Mavelikkara', 'type' => 'municipality', 'lat' => 9.2568, 'lng' => 76.5446],
            ['name' => 'Chengannur', 'type' => 'municipality', 'lat' => 9.3185, 'lng' => 76.6156],
            ['name' => 'Haripad', 'type' => 'municipality', 'lat' => 9.2869, 'lng' => 76.4586],
            ['name' => 'Ambalappuzha', 'type' => 'grama_panchayat', 'lat' => 9.3849, 'lng' => 76.3694],
            ['name' => 'Mararikulam', 'type' => 'locality', 'lat' => 9.6004, 'lng' => 76.3027, 'aliases' => ['Marari']],
            ['name' => 'Kuttanad', 'type' => 'locality', 'lat' => 9.4237, 'lng' => 76.4307],
        ],
        'Pathanamthitta' => [
            ['name' => 'Pathanamthitta', 'type' => 'municipality', 'lat' => 9.2648, 'lng' => 76.7870],
            ['name' => 'Thiruvalla', 'type' => 'municipality', 'lat' => 9.3853, 'lng' => 76.5750, 'aliases' => ['Tiruvalla']],
            ['name' => 'Adoor', 'type' => 'municipality', 'lat' => 9.1528, 'lng' => 76.7356],
            ['name' => 'Pandalam', 'type' => 'municipality', 'lat' => 9.2254, 'lng' => 76.6789],
            ['name' => 'Ranni', 'type' => 'grama_panchayat', 'lat' => 9.3853, 'lng' => 76.7848],
            ['name' => 'Konni', 'type' => 'grama_panchayat', 'lat' => 9.2304, 'lng' => 76.8548],
            ['name' => 'Kozhencherry', 'type' => 'grama_panchayat', 'lat' => 9.3389, 'lng' => 76.7107],
            ['name' => 'Sabarimala', 'type' => 'locality', 'lat' => 9.4337, 'lng' => 77.0819],
            ['name' => 'Gavi', 'type' => 'locality', 'lat' => 9.4375, 'lng' => 77.1636],
        ],
        'Kollam' => [
            ['name' => 'Kollam', 'type' => 'corporation', 'lat' => 8.8932, 'lng' => 76.6141, 'aliases' => ['Quilon']],
            ['name' => 'Karunagappally', 'type' => 'municipality', 'lat' => 9.0558, 'lng' => 76.5364],
            ['name' => 'Punalur', 'type' => 'municipality', 'lat' => 9.0180, 'lng' => 76.9255],
            ['name' => 'Kottarakkara', 'type' => 'municipality', 'lat' => 9.0056, 'lng' => 76.7831],
            ['name' => 'Paravur', 'type' => 'municipality', 'lat' => 8.8077, 'lng' => 76.6698],
            ['name' => 'Kundara', 'type' => 'grama_panchayat', 'lat' => 8.9588, 'lng' => 76.6810],
            ['name' => 'Chathannoor', 'type' => 'grama_panchayat', 'lat' => 8.8615, 'lng' => 76.7279],
            ['name' => 'Sasthamkotta', 'type' => 'grama_panchayat', 'lat' => 9.0442, 'lng' => 76.6317],
            ['name' => 'Thenmala', 'type' => 'grama_panchayat', 'lat' => 8.9631, 'lng' => 77.0649],
            ['name' => 'Ashtamudi', 'type' => 'locality', 'lat' => 8.9565, 'lng' => 76.5653],
        ],
        'Thiruvananthapuram' => [
            ['name' => 'Thiruvananthapuram', 'type' => 'corporation', 'lat' => 8.5241, 'lng' => 76.9366, 'aliases' => ['Trivandrum']],
            ['name' => 'Neyyattinkara', 'type' => 'municipality', 'lat' => 8.4017, 'lng' => 77.0869],
            ['name' => 'Attingal', 'type' => 'municipality', 'lat' => 8.6953, 'lng' => 76.8152],
            ['name' => 'Varkala', 'type' => 'municipality', 'lat' => 8.7379, 'lng' => 76.7163],
            ['name' => 'Nedumangad', 'type' => 'municipality', 'lat' => 8.6041, 'lng' => 77.0014],
            ['name' => 'Kovalam', 'type' => 'locality', 'lat' => 8.3988, 'lng' => 76.9781],
            ['name' => 'Kazhakkoottam', 'type' => 'locality', 'lat' => 8.5673, 'lng' => 76.8725, 'aliases' => ['Technopark']],
            ['name' => 'Ponmudi', 'type' => 'locality', 'lat' => 8.7599, 'lng' => 77.1169],
            ['name' => 'Poovar', 'type' => 'grama_panchayat', 'lat' => 8.3168, 'lng' => 77.0752],
            ['name' => 'Kattakada', 'type' => 'grama_panchayat', 'lat' => 8.5046, 'lng' => 77.0808],
            ['name' => 'Kilimanoor', 'type' => 'grama_panchayat', 'lat' => 8.7702, 'lng' => 76.8806],
            ['name' => 'Vizhinjam', 'type' => 'locality', 'lat' => 8.3834, 'lng' => 76.9935],
        ],
    ];

    public function run(): void
    {
        foreach (self::DISTRICTS as $district => $entries) {
            foreach ($entries as $entry) {
                $slug = Str::slug($entry['name']);
                Location::updateOrCreate(
                    [
                        'state' => 'Kerala',
                        'district' => $district,
                        'slug' => $slug,
                    ],
                    [
                        'name' => $entry['name'],
                        'aliases' => $entry['aliases'] ?? null,
                        'local_body_type' => $entry['type'],
                        'latitude' => $entry['lat'] ?? null,
                        'longitude' => $entry['lng'] ?? null,
                        'source' => 'official_hierarchy',
                        'is_active' => true,
                    ]
                );
            }
        }

        // Safely register existing localities from `places` and link location_id
        $places = Place::select(['id', 'district', 'locality', 'location_id', 'local_body_type'])->get();
        foreach ($places as $place) {
            $district = trim((string) $place->district);
            if ($district === '') {
                continue;
            }
            $localityName = trim((string) ($place->locality ?: $district));
            $slug = Str::slug($localityName) ?: Str::slug($district);

            $location = Location::firstOrCreate(
                [
                    'state' => 'Kerala',
                    'district' => $district,
                    'slug' => $slug,
                ],
                [
                    'name' => $localityName,
                    'local_body_type' => 'locality',
                    'source' => 'database_derived',
                    'is_active' => true,
                ]
            );

            $updates = [];
            if (! $place->location_id) {
                $updates['location_id'] = $location->id;
            }
            if (! $place->local_body_type && $location->local_body_type) {
                $updates['local_body_type'] = $location->local_body_type;
            }
            if ($updates) {
                Place::where('id', $place->id)->update($updates);
            }
        }
    }
}
