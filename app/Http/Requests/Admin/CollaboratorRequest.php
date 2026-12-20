<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class CollaboratorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // Al editar, si no se envía imagen se conserva la actual.
            'image' => [
                $this->route('collaborator') ? 'nullable' : 'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
            'website' => ['required', 'string', 'url:http,https', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * Permite capturar el enlace sin protocolo (www.empresa.com).
     */
    protected function prepareForValidation(): void
    {
        $website = $this->input('website');

        if (is_string($website) && $website !== '' && ! str_contains($website, '://')) {
            $this->merge(['website' => 'https://'.$website]);
        }
    }

    public function messages(): array
    {
        return [
            'name.required' => 'El nombre del colaborador es obligatorio.',
            'name.max' => 'El nombre no puede superar los 255 caracteres.',
            'image.required' => 'La imagen es obligatoria.',
            'image.image' => 'El archivo debe ser una imagen.',
            'image.mimes' => 'La imagen debe estar en formato JPG, JPEG, PNG o WEBP.',
            'image.max' => 'La imagen no puede superar los 5 MB.',
            'image.uploaded' => 'No se pudo subir la imagen. Verifica que no supere los 5 MB.',
            'website.required' => 'El enlace a la página de la empresa es obligatorio.',
            'website.url' => 'Ingresa una dirección web válida.',
            'website.max' => 'El enlace no puede superar los 255 caracteres.',
        ];
    }
}
