<?php

namespace App\Modules\Erp\Http\Controllers\Bom;

use App\Modules\Erp\Http\Controllers\Controller;
use App\Modules\Erp\Models\Bom\BomDocument;
use App\Modules\Erp\Models\Bom\BomHeader;
use App\Modules\Erp\Models\Bom\BomSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/** BOM 文档中心：规格书/图纸/认证/测试报告，按密级显示，作废走软状态。 */
class BomDocumentController extends Controller
{
    public function index(Request $request): View
    {
        $query = BomDocument::query()->with(['header', 'uploader'])->where('is_void', false);

        if ($category = $request->query('category')) {
            $query->where('category', $category);
        }

        if ($keyword = trim((string) $request->query('keyword'))) {
            $query->where('title', 'like', "%{$keyword}%");
        }

        return view('erp::bom.documents.index', [
            'documents' => $query->orderByDesc('id')->paginate(20)->withQueryString(),
            'categories' => BomDocument::CATEGORIES,
            'boms' => BomHeader::query()->orderByDesc('id')->limit(100)->get(['id', 'bom_code', 'name']),
            'maxMb' => (int) BomSetting::get('documents.max_mb', '20'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $maxMb = (int) BomSetting::get('documents.max_mb', '20');

        $data = $request->validate([
            'bom_header_id' => ['nullable', 'exists:erp.bom_headers,id'],
            'material_id' => ['nullable', 'exists:erp.materials,id'],
            'category' => ['required', 'in:spec,drawing,cert,test,other'],
            'title' => ['required', 'string', 'max:191'],
            'doc_version' => ['nullable', 'string', 'max:32'],
            'confidentiality' => ['required', 'in:normal,confidential,secret'],
            'file' => ['required', 'file', 'max:' . ($maxMb * 1024)],
        ]);

        $file = $request->file('file');
        $path = $file->store('bom-documents/' . now()->format('Y/m'), 'local');

        BomDocument::create([
            'bom_header_id' => $data['bom_header_id'] ?? null,
            'material_id' => $data['material_id'] ?? null,
            'category' => $data['category'],
            'title' => $data['title'],
            'doc_version' => $data['doc_version'] ?? null,
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime' => $file->getClientMimeType(),
            'size' => $file->getSize(),
            'confidentiality' => $data['confidentiality'],
            'uploaded_by' => auth()->id(),
        ]);

        return back()->with('success', '文档已归档：' . $data['title']);
    }

    public function download(BomDocument $document)
    {
        abort_if($document->is_void, 410, '文档已作废');

        $disk = Storage::disk('local');

        abort_unless($disk->exists($document->file_path), 404, '文件不存在');

        return $disk->download($document->file_path, $document->original_name);
    }

    public function void(BomDocument $document): RedirectResponse
    {
        $document->forceFill(['is_void' => true])->save();

        return back()->with('success', '文档已作废（保留记录，文件不再对外提供）。');
    }
}
