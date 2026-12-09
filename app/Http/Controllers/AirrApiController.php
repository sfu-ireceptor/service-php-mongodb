<?php

namespace App\Http\Controllers;

use App\AirrCell;
use App\AirrClone;
use App\AirrGeneExpression;
use App\AirrReactivity;
use App\AirrRearrangement;
use App\AirrReceptor;
use App\AirrRepertoire;
use App\AirrUtils;
use App\Info;
use Illuminate\Http\Request;

class AirrApiController extends Controller
{
    public function index()
    {
        $response['result'] = 'success';

        $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

        return response($return_response)->header('Content-Type', 'application/json');
    }

    public function info()
    {
        $response = Info::getAirrInfo();
        $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

        return response($return_response)->header('Content-Type', 'application/json');
    }

    public function swagger()
    {
    }

    public function airr_repertoire(Request $request)
    {
        // /repertoire entry point that resolves an AIRR API repertoire query request and
        //    currently returns an iReceptor API response
        // treat no parameters as an empty JSON file
        // check the raw body: invalid JSON also leaves $request->all() empty, and json_encode()
        //    would then reset json_last_error() and hide the parse error
        $content = trim($request->getContent());
        if ($content == '') {
            $params = json_encode('{}');
            $error = JSON_ERROR_NONE;
            $error_msg = '';
        } else {
            json_decode($content);
            $error = json_last_error();
            $error_msg = json_last_error_msg();
            $params = $request->json()->all();
        }
        $response = [];
        if ($error) {
            //something went bad and Laravel cound't parse the parameters as JSON
            $response['message'] = 'Unable to parse JSON parameters:' . $error_msg;

            return response($response, 400)->header('Content-Type', 'application/json');
        }

        //check non-filter parameters and return error if there is one
        $params_verify = AirrUtils::verifyParameters($params);
        if ($params_verify != null) {
            $response['message'] = 'Error in parameters: ' . $params_verify;

            return response($response, 400)->header('Content-Type', 'application/json');
        }
        $l = AirrRepertoire::airrRepertoireRequest($params);
        switch ($l) {
            case 'error':
                $response = [];
                $response['message'] = 'Unable to parse the filter.';
                $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                return response($return_response, 400)->header('Content-Type', 'application/json');
                break;
            case 'size_error':
                $response = [];
                $response['message'] = 'Invalid size parameter.';
                $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                return response($return_response, 400)->header('Content-Type', 'application/json');
                break;

            case 'from_error':
                $response = [];
                $response['message'] = 'Invalid from parameter.';
                $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                return response($return_response, 400)->header('Content-Type', 'application/json');
                break;

            default:
                //check what kind of response we have, default to JSON
                $response_type = 'json';
                if (isset($params['format']) && $params['format'] != '') {
                    $response_type = strtolower($params['format']);
                }
                $response['Info'] = AirrUtils::airrHeader();

                if (isset($params['facets'])) {
                    //facets have different formatting requirements
                    $response['Facet'] = AirrRepertoire::airrRepertoireFacetsResponse($l);
                } elseif (isset($params['distinct'])) {
                    $response['Distinct'] = AirrRepertoire::airrRepertoireDistinctResponse($l);
                } else {
                    //regular response, needs to be formatted as per AIRR standard, as
                    //	iReceptor repertoires are flat collections in MongoDB
                    $response['Repertoire'] = AirrRepertoire::airrRepertoireResponse($l, $params);
                }
        }
        $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

        return response($return_response)->header('Content-Type', 'application/json');
    }

    public function airr_repertoire_single($repertoire_id)
    {
        $repertoire = AirrRepertoire::airrRepertoireSingle($repertoire_id);
        $response['Info'] = AirrUtils::airrHeader();
        $response['Repertoire'] = AirrRepertoire::airrRepertoireResponseSingle($repertoire);

        $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

        return response($return_response)->header('Content-Type', 'application/json');
    }

    public function airr_rearrangement(Request $request)
    {
        // /repertoire entry point that resolves an AIRR API rearrangement query request and
        //    currently returns an iReceptor API response
        $params = $request->json()->all();

        $error = json_last_error();
        if ($error) {
            //something went bad and Laravel cound't parse the parameters as JSON
            $response['message'] = 'Unable to parse JSON parameters:' . json_last_error_msg();

            return response($response, 400)->header('Content-Type', 'application/json');
        }

        //check non-filter parameters and return error if there is one
        $params_verify = AirrUtils::verifyParameters($params);
        if ($params_verify != null) {
            $response['message'] = 'Error in parameters: ' . $params_verify . "\n";

            return response($response, 400)->header('Content-Type', 'application/json');
        }
        //check if we can optimize the ADC API query for our repository
        //  if so, go down optimizied query path
        if (AirrUtils::queryOptimizable($params, JSON_OBJECT_AS_ARRAY)) {
            return response()->streamDownload(function () use ($params) {
                AirrRearrangement::airrOptimizedRearrangementRequest($params, JSON_OBJECT_AS_ARRAY);
            }, null, $this->streamHeaders($params));
        } else {
            $l = AirrRearrangement::airrRearrangementRequest($params, JSON_OBJECT_AS_ARRAY);
            switch ($l) {
                case 'error':
                    $response = [];
                    $response['message'] = 'Unable to parse the filter.';
                    $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                    return response($return_response, 400)->header('Content-Type', 'application/json');
                    break;
                case 'size_error':
                    $response = [];
                    $response['message'] = 'Invalid size parameter.';
                    $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                    return response($return_response, 400)->header('Content-Type', 'application/json');
                    break;

                case 'from_error':
                    $response = [];
                    $response['message'] = 'Invalid from parameter.';
                    $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                    return response($return_response, 400)->header('Content-Type', 'application/json');
                    break;

                default:
                    //check what kind of response we have, default to JSON
                    $response_type = 'json';
                    if (isset($params['format']) && $params['format'] != '') {
                        $response_type = strtolower($params['format']);
                    }
                    if (isset($params['facets'])) {
                        $response = AirrUtils::airrHeader();

                        //facets have different formatting requirements
                        $response['Facet'] = AirrRearrangement::airrRearrangementFacetsResponse($l);

                        return response($response)->header('Content-Type', 'application/json');
                    } elseif (isset($params['distinct'])) {
                        $response = AirrUtils::airrHeader();

                        //facets have different formatting requirements
                        $response['Distinct'] = AirrRearrangement::airrRearrangementDistinctResponse($l);

                        return response($response)->header('Content-Type', 'application/json');
                    } else {
                        //regular response, needs to be formatted as per AIRR standard, as
                        //  iReceptor repertoires are flat collections in MongoDB
                        //$response['result'] = Sequence::airrRearrangementResponse($l);
                        return response()->streamDownload(function () use ($l, $response_type, $params) {
                            AirrRearrangement::airrRearrangementResponse($l, $response_type, $params);
                        }, null, $this->streamHeaders($params));
                    }
                    break;
            }
        }
    }

    public function airr_rearrangement_single($rearrangement_id)
    {
        $rearrangement = AirrRearrangement::airrRearrangementSingle($rearrangement_id);
        $response = AirrUtils::airrHeader();
        if (isset($rearrangement[0])) {
            $response['Rearrangement'] = AirrRearrangement::airrRearrangementResponseSingle($rearrangement[0]);
        } else {
            $response['Rearrangement'] = [];
        }
        $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

        return response($return_response)->header('Content-Type', 'application/json');
    }

    public function airr_clone_single($clone_id)
    {
        $clone = AirrClone::airrCloneSingle($clone_id);
        $response = AirrUtils::airrHeader();
        if (isset($clone[0])) {
            $response['Clone'] = AirrClone::airrCloneResponseSingle($clone[0]);
        } else {
            $response['Clone'] = [];
        }
        $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

        return response($return_response)->header('Content-Type', 'application/json');
    }

    public function airr_clone(Request $request)
    {
        // /ADC API entry point that resolves an AIRR API clone query request
        $params = $request->json()->all();

        $error = json_last_error();
        if ($error) {
            //something went bad and Laravel cound't parse the parameters as JSON
            $response['message'] = 'Unable to parse JSON parameters:' . json_last_error_msg();

            return response($response, 400)->header('Content-Type', 'application/json');
        }

        //check non-filter parameters and return error if there is one
        $params_verify = AirrUtils::verifyParameters($params);
        if ($params_verify != null) {
            $response['message'] = 'Error in parameters: ' . $params_verify . "\n";

            return response($response, 400)->header('Content-Type', 'application/json');
        }
        //check if we can optimize the ADC API query for our repository
        //  if so, go down optimizied query path
        if (AirrUtils::cloneQueryOptimizable($params, JSON_OBJECT_AS_ARRAY)) {
            return response()->streamDownload(function () use ($params) {
                AirrClone::airrOptimizedCloneRequest($params, JSON_OBJECT_AS_ARRAY);
            }, null, $this->streamHeaders($params));
        } else {
            $l = AirrClone::airrCloneRequest($params, JSON_OBJECT_AS_ARRAY);
            switch ($l) {
                case 'error':
                    $response = [];
                    $response['message'] = 'Unable to parse the filter.';
                    $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                    return response($return_response, 400)->header('Content-Type', 'application/json');
                    break;
                case 'size_error':
                    $response = [];
                    $response['message'] = 'Invalid size parameter.';
                    $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                    return response($return_response, 400)->header('Content-Type', 'application/json');
                    break;

                case 'from_error':
                    $response = [];
                    $response['message'] = 'Invalid from parameter.';
                    $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                    return response($return_response, 400)->header('Content-Type', 'application/json');
                    break;

                default:
                    //check what kind of response we have, default to JSON
                    $response_type = 'json';
                    if (isset($params['format']) && $params['format'] != '') {
                        $response_type = strtolower($params['format']);
                    }
                    if (isset($params['facets'])) {
                        $response = AirrUtils::airrHeader();

                        //facets have different formatting requirements
                        $response['Facet'] = AirrClone::airrCloneFacetsResponse($l);
                        $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                        return response($return_response)->header('Content-Type', 'application/json');
                    } elseif (isset($params['distinct'])) {
                        $response = AirrUtils::airrHeader();

                        //distinct has different formatting requirements
                        $response['Distinct'] = AirrClone::airrCloneDistinctResponse($l);

                        return response($response)->header('Content-Type', 'application/json');
                    } else {
                        //regular response, needs to be formatted as per AIRR standard, as
                        //  iReceptor repertoires are flat collections in MongoDB
                        //$response['result'] = Sequence::airrRearrangementResponse($l);
                        return response()->streamDownload(function () use ($l, $response_type, $params) {
                            AirrClone::airrCloneResponse($l, $response_type, $params);
                        }, null, $this->streamHeaders($params));
                    }
                    break;
            }
        }
    }

    public function airr_cell_single($cell_id)
    {
        $cell = AirrCell::airrCellSingle($cell_id);
        $response = AirrUtils::airrHeader();
        if (isset($cell[0])) {
            $response['Cell'] = AirrCell::airrCellResponseSingle($cell[0]);
        } else {
            $response['Cell'] = [];
        }
        $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

        return response($return_response)->header('Content-Type', 'application/json');
    }

    public function airr_cell(Request $request)
    {
        // /ADC API entry point that resolves an AIRR API clone query request
        $params = $request->json()->all();

        $error = json_last_error();
        if ($error) {
            //something went bad and Laravel cound't parse the parameters as JSON
            $response['message'] = 'Unable to parse JSON parameters:' . json_last_error_msg();

            return response($response, 400)->header('Content-Type', 'application/json');
        }

        //check non-filter parameters and return error if there is one
        $params_verify = AirrUtils::verifyParameters($params);
        if ($params_verify != null) {
            $response['message'] = 'Error in parameters: ' . $params_verify . "\n";

            return response($response, 400)->header('Content-Type', 'application/json');
        }
        //check if we can optimize the ADC API query for our repository
        //  if so, go down optimizied query path
        if (AirrUtils::cellQueryOptimizable($params, JSON_OBJECT_AS_ARRAY)) {
            return response()->streamDownload(function () use ($params) {
                AirrCell::airrOptimizedCellRequest($params, JSON_OBJECT_AS_ARRAY);
            }, null, $this->streamHeaders($params));
        } else {
            $l = AirrCell::airrCellRequest($params, JSON_OBJECT_AS_ARRAY);
            switch ($l) {
                case 'error':
                    $response = [];
                    $response['message'] = 'Unable to parse the filter.';
                    $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                    return response($return_response, 400)->header('Content-Type', 'application/json');
                    break;
                case 'size_error':
                    $response = [];
                    $response['message'] = 'Invalid size parameter.';
                    $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                    return response($return_response, 400)->header('Content-Type', 'application/json');
                    break;

                case 'from_error':
                    $response = [];
                    $response['message'] = 'Invalid from parameter.';
                    $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                    return response($return_response, 400)->header('Content-Type', 'application/json');
                    break;

                default:
                    //check what kind of response we have, default to JSON
                    $response_type = 'json';
                    if (isset($params['format']) && $params['format'] != '') {
                        $response_type = strtolower($params['format']);
                    }
                    if (isset($params['facets'])) {
                        $response = AirrUtils::airrHeader('Cell', false);

                        //facets have different formatting requirements
                        $response['Facet'] = AirrCell::airrCellFacetsResponse($l);
                        $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                        return response($return_response)->header('Content-Type', 'application/json');
                    } elseif (isset($params['distinct'])) {
                        $response = AirrUtils::airrHeader();

                        //distinct has different formatting requirements
                        $response['Distinct'] = AirrCell::airrCellDistinctResponse($l);

                        return response($response)->header('Content-Type', 'application/json');
                    } else {
                        //regular response, needs to be formatted as per AIRR standard, as
                        //  iReceptor repertoires are flat collections in MongoDB
                        //$response['result'] = Sequence::airrRearrangementResponse($l);
                        return response()->streamDownload(function () use ($l, $response_type, $params) {
                            AirrCell::airrCellResponse($l, $response_type, $params);
                        }, null, $this->streamHeaders($params));
                    }
                    break;
            }
        }
    }

    public function airr_gene_expression(Request $request)
    {
        // /ADC API entry point that resolves an AIRR API clone query request
        $params = $request->json()->all();

        $error = json_last_error();
        if ($error) {
            //something went bad and Laravel cound't parse the parameters as JSON
            $response['message'] = 'Unable to parse JSON parameters:' . json_last_error_msg();

            return response($response, 400)->header('Content-Type', 'application/json');
        }

        //check non-filter parameters and return error if there is one
        $params_verify = AirrUtils::verifyParameters($params);
        if ($params_verify != null) {
            $response['message'] = 'Error in parameters: ' . $params_verify . "\n";

            return response($response, 400)->header('Content-Type', 'application/json');
        }
        //check if we can optimize the ADC API query for our repository
        //  if so, go down optimizied query path
        if (AirrUtils::geneExpressionQueryOptimizable($params, JSON_OBJECT_AS_ARRAY)) {
            return response()->streamDownload(function () use ($params) {
                AirrGeneExpression::airrOptimizedGeneExpressionRequest($params, JSON_OBJECT_AS_ARRAY);
            }, null, $this->streamHeaders($params));
        } else {
            $l = AirrGeneExpression::airrGeneExpressionRequest($params, JSON_OBJECT_AS_ARRAY);
            switch ($l) {
                case 'error':
                    $response = [];
                    $response['message'] = 'Unable to parse the filter.';
                    $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                    return response($return_response, 400)->header('Content-Type', 'application/json');
                    break;
                case 'size_error':
                    $response = [];
                    $response['message'] = 'Invalid size parameter.';
                    $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                    return response($return_response, 400)->header('Content-Type', 'application/json');
                    break;

                case 'from_error':
                    $response = [];
                    $response['message'] = 'Invalid from parameter.';
                    $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                    return response($return_response, 400)->header('Content-Type', 'application/json');
                    break;

                default:
                    //check what kind of response we have, default to JSON
                    $response_type = 'json';
                    if (isset($params['format']) && $params['format'] != '') {
                        $response_type = strtolower($params['format']);
                    }
                    if (isset($params['facets'])) {
                        $response = AirrUtils::airrHeader('Gene Expression', false);

                        //facets have different formatting requirements
                        $response['Facet'] = AirrGeneExpression::airrGeneExpressionFacetsResponse($l);
                        $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                        return response($return_response)->header('Content-Type', 'application/json');
                    } elseif (isset($params['distinct'])) {
                        $response = AirrUtils::airrHeader();

                        //distinct has different formatting requirements
                        $response['Distinct'] = AirrGeneExpression::airrGeneExpressionDistinctResponse($l);

                        return response($response)->header('Content-Type', 'application/json');
                    } else {
                        //regular response, needs to be formatted as per AIRR standard, as
                        //  iReceptor repertoires are flat collections in MongoDB
                        //$response['result'] = Sequence::airrRearrangementResponse($l);
                        return response()->streamDownload(function () use ($l, $response_type, $params) {
                            AirrGeneExpression::airrGeneExpressionResponse($l, $response_type, $params);
                        }, null, $this->streamHeaders($params));
                    }
                    break;
            }
        }
    }

    public function airr_receptor(Request $request)
    {
        // /ADC API entry point that resolves an AIRR API receptor query request
        $params = $request->json()->all();

        $error = json_last_error();
        if ($error) {
            //something went bad and Laravel cound't parse the parameters as JSON
            $response['message'] = 'Unable to parse JSON parameters:' . json_last_error_msg();

            return response($response, 400)->header('Content-Type', 'application/json');
        }

        //check non-filter parameters and return error if there is one
        $params_verify = AirrUtils::verifyParameters($params);
        if ($params_verify != null) {
            $response['message'] = 'Error in parameters: ' . $params_verify . "\n";

            return response($response, 400)->header('Content-Type', 'application/json');
        }
        //check if we can optimize the ADC API query for our repository
        //  if so, go down optimizied query path
        if (AirrUtils::receptorQueryOptimizable($params, JSON_OBJECT_AS_ARRAY)) {
            return response()->streamDownload(function () use ($params) {
                AirrReceptor::airrOptimizedReceptorRequest($params, JSON_OBJECT_AS_ARRAY);
            }, null, $this->streamHeaders($params));
        } else {
            $l = AirrReceptor::airrReceptorRequest($params, JSON_OBJECT_AS_ARRAY);
            switch ($l) {
                case 'error':
                    $response = [];
                    $response['message'] = 'Unable to parse the filter.';
                    $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                    return response($return_response, 400)->header('Content-Type', 'application/json');
                    break;
                case 'size_error':
                    $response = [];
                    $response['message'] = 'Invalid size parameter.';
                    $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                    return response($return_response, 400)->header('Content-Type', 'application/json');
                    break;

                case 'from_error':
                    $response = [];
                    $response['message'] = 'Invalid from parameter.';
                    $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                    return response($return_response, 400)->header('Content-Type', 'application/json');
                    break;

                default:
                    //check what kind of response we have, default to JSON
                    $response_type = 'json';
                    if (isset($params['format']) && $params['format'] != '') {
                        $response_type = strtolower($params['format']);
                    }
                    if (isset($params['facets'])) {
                        $response = AirrUtils::airrHeader('Receptor', false);

                        //facets have different formatting requirements
                        $response['Facet'] = AirrReceptor::airrReceptorFacetsResponse($l);
                        $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                        return response($return_response)->header('Content-Type', 'application/json');
                    } elseif (isset($params['distinct'])) {
                        $response = AirrUtils::airrHeader();

                        //distinct has different formatting requirements
                        $response['Distinct'] = AirrReceptor::airrReceptorDistinctResponse($l);

                        return response($response)->header('Content-Type', 'application/json');
                    } else {
                        //regular response, needs to be formatted as per AIRR standard, as
                        //  iReceptor repertoires are flat collections in MongoDB
                        return response()->streamDownload(function () use ($l, $response_type, $params) {
                            AirrReceptor::airrReceptorResponse($l, $response_type, $params);
                        }, null, $this->streamHeaders($params));
                    }
                    break;
            }
        }
    }

    public function airr_reactivity(Request $request)
    {
        // /ADC API entry point that resolves an AIRR API clone query request
        $params = $request->json()->all();

        $error = json_last_error();
        if ($error) {
            //something went bad and Laravel cound't parse the parameters as JSON
            $response['message'] = 'Unable to parse JSON parameters:' . json_last_error_msg();

            return response($response, 400)->header('Content-Type', 'application/json');
        }

        //check non-filter parameters and return error if there is one
        $params_verify = AirrUtils::verifyParameters($params);
        if ($params_verify != null) {
            $response['message'] = 'Error in parameters: ' . $params_verify . "\n";

            return response($response, 400)->header('Content-Type', 'application/json');
        }
        //check if we can optimize the ADC API query for our repository
        //  if so, go down optimizied query path
        if (AirrUtils::reactivityQueryOptimizable($params, JSON_OBJECT_AS_ARRAY)) {
            return response()->streamDownload(function () use ($params) {
                AirrReactivity::airrOptimizedReactivityRequest($params, JSON_OBJECT_AS_ARRAY);
            }, null, $this->streamHeaders($params));
        } else {
            $l = AirrReactivity::airrReactivityRequest($params, JSON_OBJECT_AS_ARRAY);
            switch ($l) {
                case 'error':
                    $response = [];
                    $response['message'] = 'Unable to parse the filter.';
                    $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                    return response($return_response, 400)->header('Content-Type', 'application/json');
                    break;
                case 'size_error':
                    $response = [];
                    $response['message'] = 'Invalid size parameter.';
                    $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                    return response($return_response, 400)->header('Content-Type', 'application/json');
                    break;

                case 'from_error':
                    $response = [];
                    $response['message'] = 'Invalid from parameter.';
                    $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                    return response($return_response, 400)->header('Content-Type', 'application/json');
                    break;

                default:
                    //check what kind of response we have, default to JSON
                    $response_type = 'json';
                    if (isset($params['format']) && $params['format'] != '') {
                        $response_type = strtolower($params['format']);
                    }
                    if (isset($params['facets'])) {
                        $response = AirrUtils::airrHeader('Reactivity', false);

                        //facets have different formatting requirements
                        $response['Facet'] = AirrReactivity::airrReactivityFacetsResponse($l);
                        $return_response = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

                        return response($return_response)->header('Content-Type', 'application/json');
                    } elseif (isset($params['distinct'])) {
                        $response = AirrUtils::airrHeader();

                        //distinct has different formatting requirements
                        $response['Distinct'] = AirrReactivity::airrReactivityDistinctResponse($l);

                        return response($response)->header('Content-Type', 'application/json');
                    } else {
                        //regular response, needs to be formatted as per AIRR standard, as
                        //  iReceptor repertoires are flat collections in MongoDB
                        return response()->streamDownload(function () use ($l, $response_type, $params) {
                            AirrReactivity::airrReactivityResponse($l, $response_type, $params);
                        }, null, $this->streamHeaders($params));
                    }
                    break;
            }
        }
    }

    // headers for a streamed response, set on the response object so they don't depend on
    //  raw header() calls made inside the stream callback
    private function streamHeaders($params)
    {
        $response_type = 'json';
        if (isset($params['format']) && $params['format'] != '' && ! isset($params['facets'])) {
            $response_type = strtolower($params['format']);
        }
        if ($response_type == 'tsv') {
            return ['Content-Type' => 'text/tsv; charset=utf-8', 'Content-Disposition' => 'attachment;filename="data.tsv"'];
        }

        return ['Content-Type' => 'application/json; charset=utf-8'];
    }
}
