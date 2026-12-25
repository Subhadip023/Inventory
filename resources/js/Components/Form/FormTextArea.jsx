import React from "react";
import { Label, Textarea } from "flowbite-react";

const FormTextArea = ({ 
  id, 
  label, 
  type = "text", 
  placeholder = "", 
  value, 
  onChange, 
  error,
  hint,
  rows = 4,
  widht='w-full'
}) => {
  return (
    <div className={`my-2 ${widht}`}>
      <div className="mb-2 block">
        <Label htmlFor={id}>{label}</Label>
      </div>
      <Textarea
        id={id}
        type={type}
        value={value}
        placeholder={placeholder}
        rows={rows}
        onChange={onChange}
        color={error ? "failure" : "gray"}
      />
      {hint && <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">{hint}</p>}
      {error && <div className="text-red-500">{error}</div>}
    </div>
  );
};

export default FormTextArea;
