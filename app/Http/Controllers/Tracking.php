<?php

namespace App\Http\Controllers;

use App\Models\Click;
use App\Models\LinkHistory;
use App\Models\SetupRedirect;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use App\Services\TiktokService;
use Illuminate\Http\Request;
use App\Models\Campaign;
use App\Services\LinkService;
use App\Models\Profile;


class Tracking extends Controller
{
    public function __construct(
        protected TiktokService $tiktokService,
    ) {}

    public function deeplink(Request $request, LinkService $linkService) {
        $oid = data_get($request->all(), 'oid', null);
        $aid = data_get($request->all(), 'aid', null);
        $url = data_get($request->all(), 'url', null);
        $sub1 = data_get($request->all(), 'sub1', null);
        $sub2 = data_get($request->all(), 'sub2', null);
        $sub3 = data_get($request->all(), 'sub3', null);
        $sub4 = data_get($request->all(), 'sub4', null);

        if (!$oid || !$aid) {
            return response()->json(['status' => '404', 'message' => 'Link not support!'], 404, []);
        }

        $campaign = Campaign::where('id', $oid)->first();
        
        if (!$campaign) {
            return response()->json(['status' => '404', 'message' => 'Campaign not found!'], 404, []);
        }

        $user = Profile::where('affiliate_id', $aid)->first();

        if (!$user) {
            return response()->json(['status' => '404', 'message' => 'user not found!'], 404, []);
        }

        if (!$url || $url == '{target_url_encode}') {
            $url = $campaign->url;
        }

        $storeHistory = $linkService->storeHistory($oid, $user->user_id, $url, $sub1, $sub2, $sub3, $sub4);

        if (!$storeHistory['status']) {
            return response()->json(['status' => '500', 'message' => 'server error!'], 500, []);
        }

        $newClick = new Click();
        $newClick->code = bin2hex(random_bytes(20));
        $newClick->agent = $request->userAgent();
        $newClick->ip = $request->ip();
        $newClick->link_history_id = $storeHistory["id"];

        // $referer = $request->headers->get('referer');

        // $refererHost = null;
        // if ($referer) {
        //     $host = parse_url($referer, PHP_URL_HOST);
        //     $refererHost = $host ? strtolower($host) : null;

        //     Log::info('Log click: ' . $aid . ' | ' . $sub1 . ' | ' . $referer . ' | ' . $refererHost);
        // }

        try {
            $newClick->save();

            self::redirectTracking($newClick);
        } catch (\Exception $e) {
            Log::error($e->getMessage());

            return response()->json(['status' => '500', 'error', $e->getMessage()], 200, []);
        }

        // dd($storeHistory);

        // dd($oid, $aid, $url, $sub1, $sub2, $sub3, $sub4);
    }

    public function index(Request $request, string $code) {
        $linkHistory = Cache::remember("link_histories_code_{$code}", now()->addMinutes(60), function() use ($code) {
            return LinkHistory::where('code', $code)->first();
        });

        // http://localhost:8000/t/02c126c6d4b708e64fe4529190871df14d539a44

        if (!$linkHistory) {
            return response()->json(['status' => '404', 'message' => 'Not Found!'], 404, []);
        }
        
        $newClick = new Click();
        $newClick->code = bin2hex(random_bytes(20));
        $newClick->agent = $request->userAgent();
        $newClick->ip = $request->ip();
        $newClick->link_history_id = $linkHistory->id;

        try {
            $newClick->save();

            self::redirectTracking($newClick);
        } catch (\Exception $e) {
            Log::error($e->getMessage());

            return response()->json(['status' => '500', 'error', $e->getMessage()], 200, []);
        }
    }

    private function redirectTracking(Click $click) {
        $id = $click->linkHistory->campaign->code;
        $setupRediect = SetupRedirect::where('campaign_code', $id)->first();
        $rootUrl = $click->linkHistory->original_url;
        $url = null;
        if ($setupRediect) {
            if ($setupRediect['platform'] == 'involve') {
                $url = self::involveTracking($click, $setupRediect['platform_id']);
            }
            if ($setupRediect['platform'] == 'goodaff') {
                $url = self::goodaffTracking($click, $setupRediect['platform_id']);
            }
            if ($setupRediect['platform'] == 'travelpayouts') {
                $url = self::travelpayoutsTracking($click, $setupRediect['platform_id'], $setupRediect['pid'], $rootUrl);
            }
            if ($setupRediect['platform'] == 'rakuten') {
                $url = self::rakutenTracking($click, $setupRediect['platform_id'], $rootUrl);
            }
        } else {
            switch ($id) {
                case 'b0d252949e6eb6887b96d2edf3c1c245bb7a8f66':
                    // Trip.com - CPS
                    $rootUrl = $click->linkHistory->original_url;
                    if ($rootUrl == '{target_url_encode}') {
                        $rootUrl = $click->linkHistory->campaign->url;
                    }
                    $sep = stripos($rootUrl, "?") !== false ? "&" : "?";
                    $clickCode = $click->code;
                    $url = $rootUrl.$sep."Allianceid=5997657&SID=168084274&trip_sub1=".$clickCode."&trip_sub3=D1438110";
                    break;

                case '0de4601976eba5cca506aef3456de07300c48b77':
                    // Trip.com - CPS (Private)
                    $rootUrl = $click->linkHistory->original_url;
                    $sep = stripos($rootUrl, "?") !== false ? "&" : "?";
                    $clickCode = $click->code;
                    $url = $rootUrl.$sep."Allianceid=6582080&SID=221208436&trip_sub1=".$clickCode."&trip_sub3=D4029601";
                    break;

                case 'd37b1170fc1c15c0bc2c7c380e56377c60e46c6f':
                    // Trip.com new (private)
                    $rootUrl = $click->linkHistory->original_url;
                    $sep = stripos($rootUrl, "?") !== false ? "&" : "?";
                    $clickCode = $click->code;
                    $url = $rootUrl.$sep."Allianceid=7032187&SID=256027199&trip_sub1=".$clickCode."&trip_sub3=D5203956";
                    break;

                case '8beb356031b37381d91200607e9f4b0af00fca6e':
                    // KKday Global - CPS
                    $rootUrl = $click->linkHistory->original_url;
                    $sep = stripos($rootUrl, "?") !== false ? "&" : "?";
                    $clickCode = $click->code;
                    $url = $rootUrl.$sep."cid=21967&ud1=".$clickCode;
                    break;

                case '557ed886394502e839b57b068422b64026ec11fd':
                    // Viator - CPS
                    $rootUrl = $click->linkHistory->original_url;
                    $sep = stripos($rootUrl, "?") !== false ? "&" : "?";
                    $clickCode = $click->code;
                    $url = $rootUrl.$sep."pid=P00277730&mcid=42383&medium=link&campaign=".$clickCode;
                    break;

                case 'a7a1e00c8a2bfb802d24345f285605bff60701cc':
                    // GetYourGuide - CPS
                    $rootUrl = $click->linkHistory->original_url;
                    $sep = stripos($rootUrl, "?") !== false ? "&" : "?";
                    $clickCode = $click->code;
                    $url = $rootUrl.$sep."partner_id=UX9ASYC&utm_medium=online_publisher&cmp=".$clickCode;
                    break;

                case 'c89d690a6702eff441bf859bf032c7e3708e2acc':
                    // StubHub CPA
                    $rootUrl = $click->linkHistory->original_url;
                    $clickCode = $click->code;
                    $url = "https://stubhub.prf.hn/click/camref:1110lduwf/pubref:$clickCode/ar:$clickCode/[p_id:1011l599298]/destination:$rootUrl";
                    break;

                case 'e3f8c3aae144a3350476d0360242fa3354f95425':
                    // Viagogo CPA
                    $rootUrl = $click->linkHistory->original_url;
                    $clickCode = $click->code;
                    $url = "https://viagogo.prf.hn/click/camref:1100l5pHoN/pubref:$clickCode/ar:$clickCode/[p_id:1011l599298]/destination:$rootUrl";
                    break;

                case 'd1d08b6472e8e842da767b0ab6da9ac32f2e3529':
                    $rootUrl = $click->linkHistory->original_url;
                    $clickCode = $click->code;
                    $sep = stripos($rootUrl, "?") !== false ? "&" : "?";
                    $url = $rootUrl.$sep."pcs=1&cid=1953935&tag=$clickCode";
                    break;

                case '8e695f54b8441de63e8822c526ae5e580a4220bf':
                    // Gamivo Global
                    $rootUrl = $click->linkHistory->original_url;
                    $clickCode = $click->code;
                    $url = "https://gamivo.prf.hn/click/camref:1011l5IKsB/pubref:$clickCode/ar:$clickCode/[p_id:1011l599298]/destination:$rootUrl";
                    break;

                case 'be4b3d00e3339b7ff5ca9a503b1578cee2f5607a':
                    // Sunworld
                    $rootUrl = $click->linkHistory->original_url;
                    $clickCode = $click->code;
                    // $sep = stripos($rootUrl, "?") !== false ? "&" : "?";
                    // $url = $rootUrl.$sep."pcs=1&cid=1953935&tag=$clickCode";
                    $campaginId = $target = "";

                    switch ($rootUrl) {
                        // [Sun World Fansipan Legend - Vẻ đẹp đỉnh cao của Bắc bộ]
                        case 'https://booking.sunworld.vn/vi/catalog?land=SunParadiseLandSaPa&park=FSS':
                            $campaginId = 'CON000000889';
                            $target = 'https://booking.sunworld.vn/';
                            break;

                        // [Sun World Ba Den Mountain - Nóc nhà Nam bộ]
                        case 'https://booking.sunworld.vn/vi/catalog?land=SunParadiseLandTayNinh&park=SBD':
                            $campaginId = 'CON000000888';
                            $target = 'https://booking.sunworld.vn';
                            break;

                        // [Sun World Hòn Thơm - Thiên đường giải trí tại Phú Quốc]
                        case 'https://booking.sunworld.vn/vi/catalog?land=SunParadiseLandPhuQuoc&park=HTI':
                            $campaginId = 'CON000000890';
                            $target = 'https://booking.sunworld.vn/';
                            break;

                        // [Lễ hội pháo hoa quốc tế Đà Nẵng 2026]
                        case 'https://booking.sunworld.vn/en/catalog?land=SunParadiseLandDaNang&park=DIF':
                            $campaginId = 'CON000000887';
                            $target = 'https://booking.sunworld.vn/en/catalog?land=SunParadiseLandDaNang&park=DIF&date=2025-12-01&flexibleDate=1&adultQuantity=1&childQuantity=0&seniorQuantity=0';
                            break;

                        // [Sun World Ba Na Hills: Đường lên tiên cảnh]
                        case 'https://booking.sunworld.vn/vi/catalog?land=SunParadiseLandDaNang&park=BNC':
                            $campaginId = 'CON000000892';
                            $target = 'https://booking.sunworld.vn/vi/catalog';
                            break;

                        // [Sunworld Vũng Tàu - Aqua Adventure]
                        case 'https://booking.sunworld.vn/vi/catalog?land=SunParadiseLandVungTau&park=SWV':
                            $campaginId = 'CON000000886';
                            $target = 'https://booking.sunworld.vn/vi';
                            break;

                        default:
                            break;
                        }


                        $url = "https://c.trackig.site/c/v3/$campaginId/?source=deeplink_generator&network_id=85&sub=$clickCode&url=" . urlencode($target);
                    break;

                case '4fc923758331e71120c17c02d40aba466348ed26':
                    // IM8 Health CPS
                    // $rootUrl = $click->linkHistory->original_url;
                    // $clickCode = $click->code;
                    $url = "https://www.im8health.com/TKGLOBAL10";
                    break;

                case '848b8ae45b068ce2a072c2ed7d269996052c3497':
                    // viagogo UK
                    $rootUrl = $click->linkHistory->original_url;
                    $clickCode = $click->code;
                    $url = "https://prf.hn/click/camref:1011l5uGRF/pubref:$clickCode/ar:$clickCode/[p_id:1011l599298]/destination:$rootUrl";
                    break;

                case '806002fea017de4152cd2640eb6dc23d275eecf4':
                    // Ticombo - LATAM
                    $rootUrl = $click->linkHistory->original_url;
                    $clickCode = $click->code;
                    $url = "https://ticombo.prf.hn/click/camref:1110lLxQs/pubref:$clickCode/ar:$clickCode/[p_id:1011l599298]/destination:$rootUrl";
                    break;

                case '2934ae5da186469e6fa4193460760ba1000bc898':
                    // Ticombo - Mexico
                    $rootUrl = $click->linkHistory->original_url;
                    $clickCode = $click->code;
                    $url = "https://ticombo.prf.hn/click/camref:1110lLxQu/pubref:$clickCode/ar:$clickCode/[p_id:1011l599298]/destination:$rootUrl";
                    break;

                case 'b4c0c5b457f8ce0210aa1690c2c85595f79713fd':
                    // Ticombo APAC
                    $rootUrl = $click->linkHistory->original_url;
                    $clickCode = $click->code;
                    $url = "https://ticombo.prf.hn/click/camref:1110lLxQg/pubref:$clickCode/ar:$clickCode/[p_id:1011l599298]/destination:$rootUrl";
                    break;

                case '2292f233042e71ae2a4052a2855f6fa0a379f03d':
                    // Ticombo Europe
                    $rootUrl = $click->linkHistory->original_url;
                    $clickCode = $click->code;
                    $url = "https://ticombo.prf.hn/click/camref:1110lLxQh/pubref:$clickCode/ar:$clickCode/[p_id:1011l599298]/destination:$rootUrl";
                    break;

                case 'afa048dd2b20dcc90f7380a86fbcb1974a5cc9cc':
                    // Ticombo Germany
                    $rootUrl = $click->linkHistory->original_url;
                    $clickCode = $click->code;
                    $url = "https://ticombo.prf.hn/click/camref:1110lLxQi/pubref:$clickCode/ar:$clickCode/[p_id:1011l599298]/destination:$rootUrl";
                    break;

                case '417e10751f4290b9b91bb9e19c18f3ff2706706e':
                    // Ticombo Singapore
                    $rootUrl = $click->linkHistory->original_url;
                    $clickCode = $click->code;
                    $url = "https://ticombo.prf.hn/click/camref:1110lLxQt/pubref:$clickCode/ar:$clickCode/[p_id:1011l599298]/destination:$rootUrl";
                    break;

                case '69c92c91e4dee0e02eed78f8530b8854f28065ea':
                    // Ticombo Spain
                    $rootUrl = $click->linkHistory->original_url;
                    $clickCode = $click->code;
                    $url = "https://ticombo.prf.hn/click/camref:1110lLxQr/pubref:$clickCode/ar:$clickCode/[p_id:1011l599298]/destination:$rootUrl";
                    break;

                case 'c9f30827e04e04f75bb37c850ecf65aed4c73fa9':
                    // Ticombo UK
                    $rootUrl = $click->linkHistory->original_url;
                    $clickCode = $click->code;
                    $url = "https://ticombo.prf.hn/click/camref:1110lLxQj/pubref:$clickCode/ar:$clickCode/[p_id:1011l599298]/destination:$rootUrl";
                    break;

                case '7f7faa639f6228482a27b518f5aaedfc5f05e7f8':
                    // Ticombo US
                    $rootUrl = $click->linkHistory->original_url;
                    $clickCode = $click->code;
                    $url = "https://ticombo.prf.hn/click/camref:1110lLxQf/pubref:$clickCode/ar:$clickCode/[p_id:1011l599298]/destination:$rootUrl";
                    break;

                case 'e43d4fb39fac0fc95ba6b99e54f89400ed556f1c':
                    // TikTok Shop VN
                    $rootUrl = $click->linkHistory->original_url;
                    if ($rootUrl == '{target_url_encode}') {
                        $rootUrl = $click->linkHistory->campaign->url;
                    }
                    $clickCode = $click->code;
                    $url = $this->tiktokService->createLinkTiktok($clickCode, $rootUrl);
                    break;

                case '5dd2f46fde33382a520f2851da6224c913e6e50c':
                    // Shopee VN
                    $rootUrl = $click->linkHistory->original_url;
                    $rootUrl = urlencode($rootUrl);
                    $clickCode = $click->code;
                    $url = "https://s.shopee.vn/an_redir?origin_link=$rootUrl&affiliate_id=17354160109&sub_id=$clickCode----";
                    break;

                case '705843771c6bcc17a7885caada4f3ffeefac6168':
                    // Vexere.com - CPS
                    $rootUrl = $click->linkHistory->original_url;
                    // $rootUrl = urlencode($rootUrl);
                    $sep = stripos($rootUrl, "?") !== false ? "&" : "?";
                    $clickCode = $click->code;
                    $url = $rootUrl.$sep."utm_source=tkglobal&cid=$clickCode&aid=383";
                    break;

                case '28145f9cb88df8719eabdb9bf9e611f7ae809fe0':
                    // Tiqets CPS
                    $rootUrl = $click->linkHistory->original_url;
                    $rootUrl = urlencode($rootUrl);
                    $clickCode = $click->code;
                    $url = "https://tp.media/r?campaign_id=89&marker=637824&p=2074&sub_id=$clickCode&trs=423412&u=$rootUrl";
                    break;

                default:
                    # code...
                    break;
            }
        }

        return redirect()->to($url)->send();
    }

    public function involveTracking(Click $click, string $id) {
        $rootUrl = $click->linkHistory->original_url;
        $clickCode = $click->code;
        $url = "https://invl.me/$id?aff_sub=".$clickCode."&url=".urlencode($rootUrl);
        return $url;
    }

    public function goodaffTracking(Click $click, string $id) {
        $clickCode = $click->code;
        $url = "https://affilink.eu/$id/ni80lej1id?s1=$clickCode";
        return $url;
    }

    public function travelpayoutsTracking(Click $click, string $id, string $pid, string $rootUrl) {
        $clickCode = $click->code;
        $targetUrl = urlencode($rootUrl);
        $url = "https://tp.media/r?campaign_id=$id&marker=637824&p=$pid&sub_id=$clickCode&trs=429275&u=$targetUrl";
        return $url;

        // 
    }

    public function rakutenTracking(Click $click, string $id, string $rootUrl) {
        $clickCode = $click->code;
        $targetUrl = urlencode($rootUrl);
        $url = "https://click.linksynergy.com/deeplink?id=4NWxxzm0NaQ&mid=$id&murl=$targetUrl&u1=$clickCode";
        return $url;
    }
}
